<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CloneRoleRequest extends FormRequest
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
        ];
    }
}
