<?php

declare(strict_types=1);

namespace App\Http\Requests\Medical;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\ScreeningType;
use App\Http\Requests\Concerns\HasWorkerFilter;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Nurse worklist query: which screening is pending (pre-employment or
 * post-induction), optional project (one where the user has medical.screenings.view),
 * worker filters (employee no, name, positions), text search and paging.
 */
final class WorklistRequest extends FormRequest
{
    use HasWorkerFilter;

    private ?Project $resolved = null;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $project = $this->project();
        if ($project === null && $this->filled('project')) {
            return false; // unknown or deleted project
        }

        return app(PermissionResolver::class)->for($user)->has('medical.screenings.view', $project?->id);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['nullable', Rule::in([ScreeningType::PreEmployment->value, ScreeningType::PostInduction->value])],
            'project' => ['nullable', 'string', 'ulid'],
            ...$this->workerFilterRules(),
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    public function type(): ScreeningType
    {
        return ScreeningType::tryFrom((string) $this->validated('type')) ?? ScreeningType::PreEmployment;
    }

    public function project(): ?Project
    {
        $id = $this->query('project');
        if (! is_string($id) || $id === '') {
            return null;
        }

        return $this->resolved ??= Project::query()->where('public_id', $id)->first();
    }

    /** LIKE pattern with the user's wildcards escaped. */
    public function likePattern(): ?string
    {
        $search = $this->validated('search');

        return is_string($search) && trim($search) !== '' ? '%'.addcslashes(trim($search), '\\%_').'%' : null;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 25);
    }
}
