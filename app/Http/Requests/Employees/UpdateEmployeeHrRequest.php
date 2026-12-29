<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PATCH /employees/{employee}/hr: only the keys sent are changed. Project changes go through a transfer. */
final class UpdateEmployeeHrRequest extends FormRequest
{
    use EmployeeHrFields;

    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can('employees.list.edit', $employee) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');

        return [
            'employee_no' => ['sometimes', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/]+$/', Rule::unique('employees', 'employee_no')->ignore($employee->id)],
            ...$this->hrRules('sometimes'),
        ];
    }
}
