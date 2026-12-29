<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Change when an assignment is in force. Role and scope are fixed: revoke and grant again to change them. */
final class UpdateAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.users.assign') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return AssignmentDates::rules($this);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return AssignmentDates::messages();
    }
}
