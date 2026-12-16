<?php

declare(strict_types=1);

namespace App\Http\Requests\Dashboard;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

final class DashboardSummaryRequest extends FormRequest
{
    private ?Project $resolvedProject = null;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }

        $permissions = app(PermissionResolver::class)->for($user);
        $project = $this->project();

        // An unknown project id is refused rather than silently ignored.
        if ($project === null && $this->filled('project')) {
            return false;
        }

        return $project === null
            ? $permissions->has('employees.view')
            : $permissions->has('employees.view', $project->id);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'project' => ['nullable', 'string', 'ulid'],
        ];
    }

    public function project(): ?Project
    {
        $publicId = $this->query('project');
        if (! is_string($publicId) || $publicId === '') {
            return null;
        }

        return $this->resolvedProject ??= Project::query()->where('public_id', $publicId)->first();
    }
}
