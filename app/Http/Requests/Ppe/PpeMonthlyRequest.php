<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Models\Project;
use App\Models\User;
use App\Services\Ppe\PpeMonthly;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Month, project and workers of the monthly PPE report and its Excel file.
 * The user needs the permission somewhere, and on the project when one is picked.
 *
 * @phpstan-import-type MonthFilters from PpeMonthly
 */
final class PpeMonthlyRequest extends FormRequest
{
    private ?Project $project = null;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $project = $this->project();
        if ($project === null && $this->filled('project')) {
            return false; // unknown project
        }

        return $user->can($this->permission(), $project);
    }

    /** View for the page, Export for the Excel file. */
    public function permission(): string
    {
        return $this->routeIs('*.export') ? 'ppe.reports.export' : 'ppe.reports.view';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m'],
            'project' => ['nullable', 'string', 'ulid'],
            'workers' => ['nullable', 'string', 'in:employees,subcontractors'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    /** The first day of the month asked for; this month (Dubai) when none. */
    public function month(): CarbonImmutable
    {
        $month = $this->validated('month');
        $timezone = (string) config('induction.timezone');

        $picked = is_string($month) ? CarbonImmutable::createFromFormat('!Y-m', $month, $timezone) : null;

        return ($picked instanceof CarbonImmutable ? $picked : CarbonImmutable::now($timezone))->startOfMonth();
    }

    /** @return MonthFilters */
    public function filters(): array
    {
        $month = $this->month();
        $workers = $this->validated('workers');

        return [
            'project_id' => $this->project()?->id,
            'from' => $month->toDateString(),
            'to' => $month->endOfMonth()->toDateString(),
            'workers' => is_string($workers) ? $workers : null,
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }

    private function project(): ?Project
    {
        $id = $this->query('project');
        if (! is_string($id) || $id === '') {
            return null;
        }

        return $this->project ??= Project::query()->withTrashed()->where('public_id', $id)->first();
    }
}
