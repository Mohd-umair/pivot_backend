<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Models\Project;
use App\Services\Attendance\OtherSiteReport;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters of the "At another site" page and its Excel file (route group: can:attendance.other-site.view).
 *
 * @phpstan-import-type Filters from OtherSiteReport
 */
final class OtherSiteRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'project' => ['nullable', 'string', 'ulid'],
            'min_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    /** @return Filters */
    public function filters(): array
    {
        $project = $this->validated('project');
        $search = $this->validated('search');

        return [
            // An unknown project matches nothing rather than everything.
            'project_id' => is_string($project) ? (int) (Project::query()->withTrashed()->where('public_id', $project)->value('id') ?? -1) : null,
            'min_days' => (int) ($this->validated('min_days') ?? 1),
            'search' => is_string($search) ? $search : null,
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }
}
