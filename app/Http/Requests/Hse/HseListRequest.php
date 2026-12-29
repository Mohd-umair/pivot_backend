<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Requests\Concerns\HasWorkerFilter;
use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query string of the safety registers (inductions, certificates, incidents):
 * optional project (must be one where the user may see the list), status, type,
 * text search and paging, plus the worker filters (employee no, name,
 * positions) used by the induction register. Rows are limited to projects with the list's permission.
 */
abstract class HseListRequest extends FormRequest
{
    use HasWorkerFilter;

    private ?Project $resolved = null;

    /** The permission that opens this list and limits its rows. */
    abstract protected function permission(): string;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $permissions = app(PermissionResolver::class)->for($user);
        $project = $this->project();
        if ($project === null && $this->filled('project')) {
            return false; // unknown or deleted project
        }

        return $permissions->has($this->permission(), $project?->id);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => ['nullable', 'string', 'ulid'],
            'status' => ['nullable', 'string', Rule::in(['valid', 'due_soon', 'overdue', 'missing', 'no_expiry'])],
            'type' => ['nullable', 'string', 'ulid'],
            ...$this->workerFilterRules(),
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to.after_or_equal' => 'The To date must be on or after the From date.'];
    }

    /**
     * Project ids whose rows the user may read (null = all). Rows are also
     * limited by ProjectScope (employees.list.view), so both must hold.
     *
     * @return list<int>|null
     */
    public function projectIds(): ?array
    {
        $user = $this->user();

        return $user instanceof User
            ? app(PermissionResolver::class)->for($user)->projectIdsWith($this->permission())
            : [];
    }

    public function project(): ?Project
    {
        $id = $this->query('project');
        if (! is_string($id) || $id === '') {
            return null;
        }

        return $this->resolved ??= Project::query()->where('public_id', $id)->first();
    }

    public function status(): ?string
    {
        $status = $this->validated('status');

        return is_string($status) ? $status : null;
    }

    public function search(): ?string
    {
        $search = $this->validated('search');

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 25);
    }

    /** LIKE pattern with the user's wildcards escaped. */
    public function likePattern(): ?string
    {
        $search = $this->search();

        return $search === null ? null : '%'.addcslashes($search, '\\%_').'%';
    }
}
