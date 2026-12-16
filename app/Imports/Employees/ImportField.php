<?php

declare(strict_types=1);

namespace App\Imports\Employees;

/**
 * Employee fields an HR sheet column can be mapped to. The source file
 * (HR list dated 9-12-2026) fills only the first five; the rest are mapped
 * when HR starts filling them.
 */
enum ImportField: string
{
    case EmployeeNo = 'employee_no';
    case FullName = 'full_name';
    case ContractType = 'contract_type';
    case Position = 'position';
    case Project = 'project';
    case Department = 'department';
    case Nationality = 'nationality';
    case BloodGroup = 'blood_group';
    case DateOfBirth = 'date_of_birth';
    case JoiningDate = 'joining_date';

    public function label(): string
    {
        return match ($this) {
            self::EmployeeNo => 'Employee number',
            self::FullName => 'Full name',
            self::ContractType => 'Contract type',
            self::Position => 'Position',
            self::Project => 'Project (location)',
            self::Department => 'Department',
            self::Nationality => 'Nationality',
            self::BloodGroup => 'Blood group',
            self::DateOfBirth => 'Date of birth',
            self::JoiningDate => 'Joining date',
        };
    }

    public function required(): bool
    {
        return in_array($this, [self::EmployeeNo, self::FullName, self::ContractType, self::Project], true);
    }

    /** @return list<string> header texts (normalised) that map to this field automatically */
    public function synonyms(): array
    {
        return match ($this) {
            self::EmployeeNo => ['employee id', 'employee no', 'employee number', 'emp id', 'emp no', 'employee code', 'staff id'],
            self::FullName => ['employee name', 'name', 'full name', 'name of employee', 'worker name'],
            self::ContractType => ['contract type', 'contract', 'employment type'],
            self::Position => ['position name', 'position', 'designation', 'job title'],
            self::Project => ['location name', 'location', 'project', 'project name', 'site'],
            self::Department => ['department', 'department name'],
            self::Nationality => ['nationality'],
            self::BloodGroup => ['blood group', 'blood type'],
            self::DateOfBirth => ['date of birth', 'dob', 'birth date'],
            self::JoiningDate => ['joining date', 'date of joining', 'doj', 'join date'],
        };
    }

    public static function normalizeHeader(string $header): string
    {
        $text = strtolower(preg_replace('/[^A-Za-z0-9]+/', ' ', $header) ?? '');

        return trim(preg_replace('/\s+/', ' ', $text) ?? '');
    }

    /**
     * Suggested mapping: field => 0-based column index (null = not found).
     *
     * @param  array<int, string>  $headers
     * @return array<string, int|null>
     */
    public static function suggest(array $headers): array
    {
        $normalized = array_map(self::normalizeHeader(...), $headers);
        $mapping = [];
        $used = [];

        foreach (self::cases() as $field) {
            $mapping[$field->value] = null;
            foreach ($field->synonyms() as $synonym) {
                $index = array_search($synonym, $normalized, true);
                if ($index !== false && ! in_array($index, $used, true)) {
                    $mapping[$field->value] = $index;
                    $used[] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }
}
