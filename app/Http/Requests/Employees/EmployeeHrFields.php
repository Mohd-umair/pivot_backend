<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Enums\BloodGroup;
use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Department;
use App\Models\Nationality;
use App\Models\Position;
use Illuminate\Validation\Rule;

/**
 * Validation and mapping of the HR fields shared by create and update.
 * The API speaks public ids (ULID / ISO code); this maps them to columns.
 */
trait EmployeeHrFields
{
    /**
     * @param  'required'|'sometimes'  $presence
     * @return array<string, mixed>
     */
    protected function hrRules(string $presence): array
    {
        return [
            'full_name' => [$presence, 'string', 'min:2', 'max:255'],
            'contract_type' => [$presence, Rule::enum(ContractType::class)],
            'status' => ['sometimes', Rule::enum(EmployeeStatus::class)],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'after:1940-01-01', 'before:-14 years'],
            'joining_date' => ['nullable', 'date_format:Y-m-d', 'after:1980-01-01', 'before_or_equal:+1 year'],
            'nationality' => ['nullable', 'string', 'size:2', Rule::exists('nationalities', 'iso2')->whereNull('deleted_at')],
            'department' => ['nullable', 'string', Rule::exists('departments', 'public_id')->whereNull('deleted_at')],
            'position' => ['nullable', 'string', Rule::exists('positions', 'public_id')->whereNull('deleted_at')],
            'blood_group' => ['nullable', Rule::enum(BloodGroup::class)],
            'previous_engagement_note' => ['nullable', 'string', 'max:2000'],
            'other_info' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** ISO codes and enum-like values are accepted in any case. */
    protected function prepareForValidation(): void
    {
        foreach (['nationality', 'contract_type', 'blood_group'] as $key) {
            $value = $this->input($key);
            if (is_string($value)) {
                $this->merge([$key => strtoupper(trim($value))]);
            }
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date_of_birth.before' => 'The employee must be at least 14 years old.',
            'employee_no.unique' => 'This employee number already exists (it may belong to a deleted record).',
            'employee_no.regex' => 'Use letters, digits, "-" or "/" only.',
        ];
    }

    /**
     * Validated input mapped to employees columns (only keys that were sent).
     *
     * @return array<string, mixed>
     */
    public function employeeAttributes(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        $columns = [];

        foreach (['employee_no', 'full_name', 'contract_type', 'status', 'date_of_birth', 'joining_date', 'blood_group', 'previous_engagement_note', 'other_info'] as $key) {
            if (array_key_exists($key, $data)) {
                $columns[$key] = is_string($data[$key]) ? trim(preg_replace('/\s+/u', ' ', $data[$key]) ?? '') : $data[$key];
            }
        }
        if (array_key_exists('nationality', $data)) {
            $columns['nationality_id'] = is_string($data['nationality'])
                ? Nationality::query()->where('iso2', strtoupper($data['nationality']))->value('id')
                : null;
        }
        if (array_key_exists('department', $data)) {
            $columns['department_id'] = is_string($data['department'])
                ? Department::query()->where('public_id', $data['department'])->value('id')
                : null;
        }
        if (array_key_exists('position', $data)) {
            $columns['position_id'] = is_string($data['position'])
                ? Position::query()->where('public_id', $data['position'])->value('id')
                : null;
        }

        return $columns;
    }
}
