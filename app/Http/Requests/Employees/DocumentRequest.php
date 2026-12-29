<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Models\Employee;
use App\Models\EmployeeIdentityDocument;
use Illuminate\Foundation\Http\FormRequest;

/** Add (POST) or change (PATCH) one identity document. Each needs its own permission on the employee. */
final class DocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can($this->route('identityDocument') === null ? 'employees.documents.add' : 'employees.documents.edit', $employee) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $existing = $this->route('identityDocument');
        $existing = $existing instanceof EmployeeIdentityDocument ? $existing : null;
        $type = $this->input('doc_type', $existing?->doc_type->value);

        return DocumentRules::for('', is_string($type) ? $type : null, $existing?->id, partial: $existing !== null);
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        if (isset($data['doc_number']) && is_string($data['doc_number'])) {
            $data['doc_number'] = strtoupper(trim($data['doc_number']));
        }

        return $data;
    }
}
