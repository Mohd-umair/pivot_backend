<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Grant a role to a user on one project, or on all projects (project = null). */
final class StoreAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.users.assign') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', 'ulid', Rule::exists('roles', 'public_id')->whereNull('deleted_at')],
            'project' => ['present', 'nullable', 'string', 'ulid', Rule::exists('projects', 'public_id')->whereNull('deleted_at')],
            ...AssignmentDates::rules($this),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return AssignmentDates::messages();
    }
}
