<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Contracts\Auth\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreRoleRequest extends FormRequest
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
            'description' => ['nullable', 'string', 'max:500'],
            'colour' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_active' => ['sometimes', 'boolean'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::in(app(PermissionCatalog::class)->keys())],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        // Deleted roles are kept (soft delete) for the audit trail, so their names stay taken.
        return ['name.unique' => 'A role with this name already exists, or existed and was deleted. Choose a different name.'];
    }
}
