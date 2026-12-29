<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Contracts\Auth\PermissionCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreRoleRequest extends FormRequest
{
    use ChecksRoleName;

    public function authorize(): bool
    {
        return $this->user()?->can('admin.roles.add') ?? false;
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
}
