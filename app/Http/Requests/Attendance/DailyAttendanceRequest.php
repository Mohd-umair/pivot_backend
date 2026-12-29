<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Models\Project;
use App\Services\Attendance\DailyAttendance;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the Daily attendance page (route: can:attendance.daily.view).
 *
 * @phpstan-import-type Filters from DailyAttendance
 */
final class DailyAttendanceRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
            'project' => ['nullable', 'string', 'ulid'],
            'who' => ['nullable', Rule::in(DailyAttendance::WHO)],
            'show' => ['nullable', Rule::in(DailyAttendance::SHOW)],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    /** @return Filters */
    public function filters(): array
    {
        $project = $this->validated('project');

        return [
            'date' => (string) ($this->validated('date') ?? $this->today()),
            // An unknown project matches nothing rather than everything.
            'project_id' => is_string($project) ? (int) (Project::query()->withTrashed()->where('public_id', $project)->value('id') ?? -1) : null,
            'who' => $this->validated('who'),
            'show' => $this->validated('show'),
            'search' => trim((string) $this->validated('search')),
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }

    private function today(): string
    {
        return BusinessDate::today();
    }
}
