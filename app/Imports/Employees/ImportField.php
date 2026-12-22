<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Enums\IdentityDocumentType;

/**
 * Employee fields a sheet column can be mapped to. Only the employee number is
 * always needed: a file may bring just a few columns for employees the app
 * already has. New employees also need the fields in neededForNew().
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
    case PassportNo = 'passport_no';
    case PassportExpiry = 'passport_expiry';
    case VisaNo = 'visa_no';
    case VisaExpiry = 'visa_expiry';
    case EmiratesIdNo = 'emirates_id_no';
    case EmiratesIdExpiry = 'emirates_id_expiry';
    case InsuranceNo = 'insurance_no';
    case InsuranceExpiry = 'insurance_expiry';
    case EmergencyName = 'emergency_name';
    case EmergencyPhone = 'emergency_phone';
    case PreviousEngagement = 'previous_engagement_note';
    case OtherInfo = 'other_info';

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
            self::PassportNo => 'Passport number',
            self::PassportExpiry => 'Passport expiry',
            self::VisaNo => 'Residence visa number',
            self::VisaExpiry => 'Residence visa expiry',
            self::EmiratesIdNo => 'Emirates ID number',
            self::EmiratesIdExpiry => 'Emirates ID expiry',
            self::InsuranceNo => 'Medical insurance number',
            self::InsuranceExpiry => 'Medical insurance expiry',
            self::EmergencyName => 'Emergency contact name',
            self::EmergencyPhone => 'Emergency contact phone',
            self::PreviousEngagement => 'Previous engagement',
            self::OtherInfo => 'Other information',
        };
    }

    public function required(): bool
    {
        return $this === self::EmployeeNo;
    }

    /** A new employee cannot be created without these. */
    public function neededForNew(): bool
    {
        return in_array($this, [self::EmployeeNo, self::FullName, self::ContractType, self::Project], true);
    }

    /** ID numbers: never repeated in messages, previews or the error report. */
    public function sensitive(): bool
    {
        return in_array($this, [self::PassportNo, self::VisaNo, self::EmiratesIdNo, self::InsuranceNo], true);
    }

    /** @return list<self> fields whose values must exist in the app; unknown ones can be matched by the user */
    public static function matchable(): array
    {
        return [self::ContractType, self::Project, self::Position, self::Department, self::Nationality, self::BloodGroup];
    }

    /** @return list<array{type: IdentityDocumentType, number: self, expiry: self}> */
    public static function documents(): array
    {
        return [
            ['type' => IdentityDocumentType::Passport, 'number' => self::PassportNo, 'expiry' => self::PassportExpiry],
            ['type' => IdentityDocumentType::ResidenceVisa, 'number' => self::VisaNo, 'expiry' => self::VisaExpiry],
            ['type' => IdentityDocumentType::EmiratesId, 'number' => self::EmiratesIdNo, 'expiry' => self::EmiratesIdExpiry],
            ['type' => IdentityDocumentType::MedicalInsurance, 'number' => self::InsuranceNo, 'expiry' => self::InsuranceExpiry],
        ];
    }

    /** @return list<string> header texts (normalised) that map to this field automatically */
    public function synonyms(): array
    {
        return match ($this) {
            self::EmployeeNo => ['employee id', 'employee no', 'employee number', 'emp id', 'emp no', 'employee code', 'staff id'],
            self::FullName => ['employee name', 'name', 'full name', 'name of employee', 'worker name'],
            self::ContractType => ['contract type', 'contract', 'employment type', 'employee type', 'category'],
            self::Position => ['position name', 'position', 'designation', 'job title'],
            self::Project => ['location name', 'location', 'project', 'project name', 'site'],
            self::Department => ['department', 'department name', 'dept', 'dept name'],
            self::Nationality => ['nationality'],
            self::BloodGroup => ['blood group', 'blood type'],
            self::DateOfBirth => ['date of birth', 'dob', 'birth date'],
            self::JoiningDate => ['joining date', 'date of joining', 'doj', 'join date'],
            self::PassportNo => ['passport no', 'passport number', 'passport'],
            self::PassportExpiry => ['passport expiry', 'passport expiry date', 'passport exp date'],
            self::VisaNo => ['residence visa permit no', 'residence visa no', 'visa no', 'visa number', 'residence permit no'],
            self::VisaExpiry => ['visa expiry', 'visa expiry date', 'residence visa expiry'],
            self::EmiratesIdNo => ['emirates id no', 'emirates id number', 'emirates id', 'eid', 'eid no'],
            self::EmiratesIdExpiry => ['emirates id expiry', 'emirates id expiry date', 'eid expiry'],
            self::InsuranceNo => ['medical insurance details', 'medical insurance no', 'medical insurance number', 'insurance no', 'insurance card no'],
            self::InsuranceExpiry => ['medical insurance expiry', 'insurance expiry', 'insurance expiry date'],
            self::EmergencyName => ['emergency contact name', 'emergency contact person'],
            self::EmergencyPhone => ['emergency contact number s', 'emergency contact number', 'emergency contact no', 'emergency contact', 'emergency phone'],
            self::PreviousEngagement => ['previous engagement with pivot', 'previous engagement'],
            self::OtherInfo => ['other relevant information of the employee', 'other information', 'remarks'],
        };
    }

    /** Lower case words only. A note in brackets, like "(Copy to be saved with HSE)", is left out; "(s)" stays. */
    public static function normalizeHeader(string $header): string
    {
        $header = preg_replace('/\([^)]{3,}\)/', ' ', $header) ?? $header;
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
