<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Models\Employee;
use App\Models\EmployeeEmergencyContact;
use Illuminate\Foundation\Http\FormRequest;

/** Add (POST) or change (PATCH) one emergency contact. Each needs its own permission on the employee. */
final class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can($this->route('emergencyContact') === null ? 'employees.contacts.add' : 'employees.contacts.edit', $employee) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return DocumentRules::contact('', partial: $this->route('emergencyContact') instanceof EmployeeEmergencyContact);
    }
}
