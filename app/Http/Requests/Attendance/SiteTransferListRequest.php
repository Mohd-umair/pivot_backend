<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters of the "Transfer requests" page (route group: can:attendance.transfer-requests.view). */
final class SiteTransferListRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // waiting: needs OK or Reject; decided: OK'd or rejected; erp: OK'd, but the ERP still names the old project.
            'list' => ['nullable', Rule::in(['waiting', 'decided', 'erp'])],
            'project' => ['nullable', 'string', 'ulid'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    public function list(): string
    {
        return (string) ($this->validated('list') ?? 'waiting');
    }

    /** An unknown project matches nothing rather than everything. */
    public function projectId(): ?int
    {
        $project = $this->validated('project');

        return is_string($project) ? (int) (Project::query()->withTrashed()->where('public_id', $project)->value('id') ?? -1) : null;
    }

    public function search(): string
    {
        return trim((string) $this->validated('search'));
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }
}
