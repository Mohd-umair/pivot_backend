<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CloneRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('roles.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('roles', 'name')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        // Deleted roles are kept (soft delete) for the audit trail, so their names stay taken.
        return ['name.unique' => 'A role with this name already exists, or existed and was deleted. Choose a different name.'];
    }
}
