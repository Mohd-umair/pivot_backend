<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Enums\BloodGroup;
use App\Enums\ContractType;
use App\Enums\IdentityDocumentType;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Turns one row of raw cells into clean employee values and a list of
 * problems. A problem either skips the row (no usable employee number,
 * unknown contract type) or only leaves out that one value.
 *
 * Project, position and department stay TEXT here: whether an unknown one is a
 * problem or a new record depends on the user's confirmation, decided by the
 * caller. ID numbers are never repeated in a message.
 *
 * @phpstan-type Document array{type: IdentityDocumentType, number: string, expiry: string|null}
 * @phpstan-type MappedRow array{employee_no: string, full_name: string|null, contract_type: ContractType|null, project: string|null, position: string|null, department: string|null, nationality_id: int|null, blood_group: BloodGroup|null, date_of_birth: string|null, joining_date: string|null, previous_engagement_note: string|null, other_info: string|null, documents: list<Document>, phones: list<string>, contact_name: string|null}
 * @phpstan-type Problem array{column: string, message: string, skips: bool}
 */
final readonly class RowMapper
{
    /** @param array<string, int|null> $mapping field => 0-based column index */
    public function __construct(private array $mapping, private LookupIndex $lookups) {}

    /**
     * @param  array<int, mixed>  $cells
     * @return array{0: MappedRow|null, 1: list<Problem>} null row = it cannot be imported
     */
    public function map(array $cells): array
    {
        $problems = [];

        $employeeNo = $this->text($cells, ImportField::EmployeeNo);
        if ($employeeNo === null) {
            return [null, [self::problem(ImportField::EmployeeNo, 'Employee number is empty.')]];
        }
        if (preg_match('/^[A-Za-z0-9\-\/]{1,30}$/', $employeeNo) !== 1) {
            return [null, [self::problem(ImportField::EmployeeNo, "\"{$employeeNo}\" is not a valid employee number.")]];
        }

        $name = $this->text($cells, ImportField::FullName);
        if ($name !== null && mb_strlen($name) > 255) {
            $problems[] = self::problem(ImportField::FullName, 'Name is longer than 255 characters.');
        }

        $contract = null;
        $contractText = $this->text($cells, ImportField::ContractType);
        if ($contractText !== null) {
            $contract = $this->lookups->resolve(ImportField::ContractType, $contractText);
            if ($contract === null && ! $this->lookups->isChosen(ImportField::ContractType, $contractText)) {
                $problems[] = self::problem(ImportField::ContractType, "\"{$contractText}\" is not Labour or Staff.");
            }
        }

        // Only filled cells are touched later, so an empty column never wipes
        // a value someone entered in the app.
        $row = [
            'employee_no' => $employeeNo,
            'full_name' => $name,
            'contract_type' => $contract,
            'project' => $this->lookupText($cells, ImportField::Project),
            'position' => $this->lookupText($cells, ImportField::Position),
            'department' => $this->lookupText($cells, ImportField::Department),
            'nationality_id' => $this->known($cells, ImportField::Nationality, 'Unknown nationality "%s".', $problems),
            'blood_group' => $this->known($cells, ImportField::BloodGroup, '"%s" is not a blood group.', $problems),
            'date_of_birth' => $this->date($cells, ImportField::DateOfBirth, $problems),
            'joining_date' => $this->date($cells, ImportField::JoiningDate, $problems),
            'previous_engagement_note' => $this->note($cells, ImportField::PreviousEngagement),
            'other_info' => $this->note($cells, ImportField::OtherInfo),
            'documents' => $this->documents($cells, $problems),
            'phones' => $this->phones($cells, $problems),
            'contact_name' => $this->contactName($cells),
        ];

        /** @var MappedRow $row */
        return [self::skips($problems) ? null : $row, $problems];
    }

    /**
     * What a row lacks to create an employee the app does not have yet.
     *
     * @param  MappedRow  $row
     * @return list<Problem>
     */
    public static function missingForNew(array $row): array
    {
        $problems = [];
        foreach ([ImportField::FullName, ImportField::ContractType, ImportField::Project] as $field) {
            if ($row[$field->value] === null) {
                $problems[] = self::problem($field, "{$field->label()} is empty. A new employee needs it.");
            }
        }

        return $problems;
    }

    /** @param list<Problem> $problems */
    public static function skips(array $problems): bool
    {
        return in_array(true, array_column($problems, 'skips'), true);
    }

    /** @return Problem */
    public static function problem(ImportField $field, string $message, bool $skips = true): array
    {
        return ['column' => $field->label(), 'message' => $message, 'skips' => $skips];
    }

    /**
     * Texts of the fields the user can match, for the preview.
     *
     * @param  array<int, mixed>  $cells
     * @return array<string, string>
     */
    public function matchableTexts(array $cells): array
    {
        $texts = [];
        foreach (ImportField::matchable() as $field) {
            $text = $field === ImportField::ContractType ? $this->text($cells, $field) : $this->optional($cells, $field);
            if ($text !== null) {
                $texts[$field->value] = $text;
            }
        }

        return $texts;
    }

    /**
     * The mapped cells as text, for the error report. ID numbers are left out:
     * they are stored encrypted and the report is not.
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
                $out[$field->value] = match (true) {
                    $raw === null => null,
                    $field->sensitive() => '(see the file)',
                    default => (string) $raw,
                };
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
     * Trimmed, inner spaces and control characters collapsed (the source has
     * double spaces and stray tabs); null when empty.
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
        $value = trim(preg_replace('/[\s\p{Cc}]+/u', ' ', (string) $raw) ?? '');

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

    /**
     * Like optional(), and empty too when the user chose to leave this text empty.
     *
     * @param  array<int, mixed>  $cells
     */
    private function lookupText(array $cells, ImportField $field): ?string
    {
        $text = $this->optional($cells, $field);

        return $text !== null && $this->lookups->isChosen($field, $text) && $this->lookups->resolve($field, $text) === null ? null : $text;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  list<Problem>  $problems
     */
    private function known(array $cells, ImportField $field, string $message, array &$problems): int|ContractType|BloodGroup|null
    {
        $text = $this->lookupText($cells, $field);
        if ($text === null) {
            return null;
        }
        $value = $this->lookups->resolve($field, $text);
        if ($value === null) {
            $problems[] = self::problem($field, sprintf($message, $text), skips: false);
        }

        return $value;
    }

    /** @param array<int, mixed> $cells */
    private function note(array $cells, ImportField $field): ?string
    {
        $text = $this->optional($cells, $field);

        return $text === null ? null : mb_substr($text, 0, 2000);
    }

    /** @param array<int, mixed> $cells */
    private function contactName(array $cells): ?string
    {
        $name = $this->optional($cells, ImportField::EmergencyName);

        return $name === null ? null : mb_substr($name, 0, 150);
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  list<Problem>  $problems
     * @return list<Document>
     */
    private function documents(array $cells, array &$problems): array
    {
        $documents = [];
        foreach (ImportField::documents() as $doc) {
            $number = $this->optional($cells, $doc['number']);
            if ($number === null) {
                continue;
            }
            if (preg_match('/\d/', $number) !== 1) {
                // "UNDER PROCESS" and the like: no number yet, so nothing secret to hide.
                $problems[] = self::problem($doc['number'], '"'.mb_substr($number, 0, 60).'" is not a number.', skips: false);

                continue;
            }
            if (preg_match('/^[A-Za-z0-9 \-\/.]{3,40}$/', $number) !== 1) {
                $problems[] = self::problem($doc['number'], 'The number has a sign that is not allowed, or is too short or too long.', skips: false);

                continue;
            }
            $documents[] = ['type' => $doc['type'], 'number' => strtoupper($number), 'expiry' => $this->date($cells, $doc['expiry'], $problems)];
        }

        return $documents;
    }

    /**
     * One or two numbers in a cell ("050 1234567 / 055 7654321").
     *
     * @param  array<int, mixed>  $cells
     * @param  list<Problem>  $problems
     * @return list<string>
     */
    private function phones(array $cells, array &$problems): array
    {
        $text = $this->optional($cells, ImportField::EmergencyPhone);
        if ($text === null) {
            return [];
        }
        $phones = array_values(array_filter(array_map('trim', preg_split('/[\/,;&]+/', $text) ?: []), fn (string $p): bool => $p !== ''));
        $valid = array_values(array_filter($phones, fn (string $p): bool => preg_match('/^\+?[0-9 ()\-]{6,20}$/', $p) === 1));
        if (count($valid) < count($phones) || count($valid) > 2) {
            $problems[] = self::problem(ImportField::EmergencyPhone, 'Not every part is a phone number, or there are more than two.', skips: false);
        }

        return array_slice($valid, 0, 2);
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  list<Problem>  $problems
     */
    private function date(array $cells, ImportField $field, array &$problems): ?string
    {
        $text = $this->optional($cells, $field);
        if ($text === null) {
            return null;
        }
        $date = self::parseDate($this->raw($cells, $field), $text);
        if ($date === null) {
            $problems[] = self::problem($field, "\"{$text}\" is not a date.", skips: false);
        }

        return $date;
    }

    private static function parseDate(mixed $raw, string $text): ?string
    {
        try {
            if (is_int($raw) || is_float($raw)) {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $raw))->toDateString();
            }
            foreach (['Y-m-d', 'Y-m-d H:i:s', 'd/m/Y', 'j/n/Y', 'd-m-Y', 'j-n-Y', 'd.m.Y', 'j.n.Y', 'd-M-Y', 'j-M-Y', 'd-M-y', 'd M Y', 'j M Y'] as $format) {
                // Not Carbon: it throws on the first format that does not fit.
                $date = DateTimeImmutable::createFromFormat("!{$format}", $text);
                if ($date !== false && strcasecmp($date->format($format), $text) === 0) {
                    return $date->format('Y-m-d');
                }
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
