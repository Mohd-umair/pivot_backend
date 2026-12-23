<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** OK (with the project, at a shared gate) or Reject (with an optional reason). */
final class DecideSiteTransferRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'project' => ['nullable', 'string', Rule::exists('projects', 'public_id')->where('company_id', $user->company_id)->whereNull('deleted_at')],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function project(): ?Project
    {
        $id = $this->validated('project');

        return is_string($id) ? Project::query()->where('public_id', $id)->first() : null;
    }

    public function note(): ?string
    {
        $note = trim((string) $this->validated('note'));

        return $note === '' ? null : $note;
    }
}
