<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Enums\BloodGroup;
use App\Enums\ContractType;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Turns one row of raw cells into clean employee values, or a list of
 * problems ("column => message") that go to import_row_errors.
 *
 * Project, position and department stay TEXT here: whether an unknown one is an
 * error or a new record depends on the user's confirmation, decided by the caller.
 *
 * @phpstan-type MappedRow array{employee_no: string, full_name: string, contract_type: ContractType, project: string, position: string|null, department: string|null, nationality_id?: int|null, blood_group?: BloodGroup|null, date_of_birth?: string|null, joining_date?: string|null}
 * @phpstan-type ResolvedRow array{employee_no: string, full_name: string, contract_type: ContractType, project: string, position: string|null, department: string|null, nationality_id?: int|null, blood_group?: BloodGroup|null, date_of_birth?: string|null, joining_date?: string|null, project_id: int|null, position_id: int|null, department_id: int|null}
 * @phpstan-type Problem array{column: string, message: string}
 */
final readonly class RowMapper
{
    /** @param array<string, int|null> $mapping field => 0-based column index */
    public function __construct(private array $mapping, private LookupIndex $lookups) {}

    /**
     * @param  array<int, mixed>  $cells
     * @return array{0: MappedRow|null, 1: list<Problem>}
     */
    public function map(array $cells): array
    {
        $problems = [];
        $text = fn (ImportField $f): ?string => $this->text($cells, $f);

        $employeeNo = $text(ImportField::EmployeeNo);
        if ($employeeNo === null) {
            $problems[] = $this->problem(ImportField::EmployeeNo, 'Employee number is empty.');
        } elseif (preg_match('/^[A-Za-z0-9\-\/]{1,30}$/', $employeeNo) !== 1) {
            $problems[] = $this->problem(ImportField::EmployeeNo, "\"{$employeeNo}\" is not a valid employee number.");
        }

        $name = $text(ImportField::FullName);
        if ($name === null) {
            $problems[] = $this->problem(ImportField::FullName, 'Name is empty.');
        } elseif (mb_strlen($name) > 255) {
            $problems[] = $this->problem(ImportField::FullName, 'Name is longer than 255 characters.');
        }

        $contract = $this->contractType($text(ImportField::ContractType));
        if ($contract === null) {
            $raw = $text(ImportField::ContractType);
            $problems[] = $this->problem(ImportField::ContractType, $raw === null ? 'Contract type is empty.' : "\"{$raw}\" is not Labour or Staff.");
        }

        $project = $text(ImportField::Project);
        if ($project === null) {
            $problems[] = $this->problem(ImportField::Project, 'Project (location) is empty.');
        }

        $row = [
            'employee_no' => (string) $employeeNo,
            'full_name' => (string) $name,
            'contract_type' => $contract ?? ContractType::Labour,
            'project' => (string) $project,
            'position' => $text(ImportField::Position),
            'department' => $this->optional($cells, ImportField::Department),
        ];

        // Optional columns: only touched when mapped AND filled, so an empty
        // column never wipes a value someone entered in the app.
        if (($value = $this->optional($cells, ImportField::Nationality)) !== null) {
            $row['nationality_id'] = $this->lookups->nationality($value)
                ?? $this->fail($problems, ImportField::Nationality, "Unknown nationality \"{$value}\".");
        }
        if (($value = $this->optional($cells, ImportField::BloodGroup)) !== null) {
            $row['blood_group'] = $this->bloodGroup($value)
                ?? $this->fail($problems, ImportField::BloodGroup, "\"{$value}\" is not a blood group.");
        }
        foreach ([ImportField::DateOfBirth, ImportField::JoiningDate] as $field) {
            if ($this->optional($cells, $field) !== null) {
                $raw = $this->raw($cells, $field);
                $row[$field->value] = $this->date($raw)
                    ?? $this->fail($problems, $field, "\"{$raw}\" is not a date.");
            }
        }

        /** @var MappedRow $row */
        return [$problems === [] ? $row : null, $problems];
    }

    /**
     * The mapped cells as text, for the error report.
     *
     * @param  array<int, mixed>  $cells
     * @return array<string, string|null>
     */
    public function original(array $cells): array
    {
        $out = [];
        foreach (ImportField::cases() as $field) {
            if (($this->mapping[$field->value] ?? null) !== null) {
                $raw = $this->raw($cells, $field);
                $out[$field->value] = $raw === null ? null : (string) $raw;
            }
        }

        return $out;
    }

    /** @param array<int, mixed> $cells */
    private function raw(array $cells, ImportField $field): mixed
    {
        $index = $this->mapping[$field->value] ?? null;

        return $index === null ? null : ($cells[$index] ?? null);
    }

    /**
     * Trimmed, inner spaces collapsed (the source has double spaces); null when empty.
     *
     * @param  array<int, mixed>  $cells
     */
    private function text(array $cells, ImportField $field): ?string
    {
        $raw = $this->raw($cells, $field);
        if ($raw === null) {
            return null;
        }
        if (is_float($raw) && floor($raw) === $raw) {
            $raw = (int) $raw; // 63828.0 => "63828"
        }
        $value = trim(preg_replace('/\s+/u', ' ', (string) $raw) ?? '');

        return $value === '' ? null : $value;
    }

    /**
     * Text of an optional column. Excel lookups write 0 for an empty source
     * cell, so a lone 0 means "not filled" here.
     *
     * @param  array<int, mixed>  $cells
     */
    private function optional(array $cells, ImportField $field): ?string
    {
        $value = $this->text($cells, $field);

        return $value === '0' ? null : $value;
    }

    private function contractType(?string $value): ?ContractType
    {
        return match (strtoupper((string) $value)) {
            'LABOUR', 'LABOR', 'LABOURER', 'WORKER' => ContractType::Labour,
            'STAFF' => ContractType::Staff,
            default => null,
        };
    }

    private function bloodGroup(string $value): ?BloodGroup
    {
        $v = strtoupper(str_replace(' ', '', $value));
        $v = str_replace(['POSITIVE', 'POS', '+VE', 'VE+'], '+', $v);
        $v = str_replace(['NEGATIVE', 'NEG', '-VE', 'VE-'], '-', $v);

        return BloodGroup::tryFrom($v);
    }

    private function date(mixed $raw): ?string
    {
        try {
            if (is_int($raw) || is_float($raw)) {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $raw))->toDateString();
            }
            $text = trim((string) $raw);
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd-M-Y', 'd-M-y', 'd M Y'] as $format) {
                $date = CarbonImmutable::createFromFormat("!{$format}", $text);
                if ($date !== null && $date->format($format) === $text) {
                    return $date->toDateString();
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /** @return Problem */
    private function problem(ImportField $field, string $message): array
    {
        return ['column' => $field->label(), 'message' => $message];
    }

    /** @param list<Problem> $problems */
    private function fail(array &$problems, ImportField $field, string $message): null
    {
        $problems[] = $this->problem($field, $message);

        return null;
    }
}
