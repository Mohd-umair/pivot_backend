<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Models\Project;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query of the allotment list, a project's stock and the subcontractor list:
 * an optional project (required for the stock) where the user holds the View
 * permission of that page.
 */
final class PpeAllotmentListRequest extends FormRequest
{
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

        return $user->can($this->permission(), $project);
    }

    /** The subcontractor list uses the same query. */
    public function permission(): string
    {
        return $this->routeIs('*.subcontractor-issues.*') ? 'ppe.subcontractors.view' : 'ppe.stock.view';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => [$this->routeIs('api.v1.ppe.stock') ? 'required' : 'nullable', 'string', 'ulid'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return ['project.required' => 'Choose a project to see its stock.'];
    }

    public function project(): ?Project
    {
        $id = $this->query('project');
        if (! is_string($id) || $id === '') {
            return null;
        }

        return $this->resolved ??= Project::query()->where('public_id', $id)->first();
    }

    /** LIKE pattern with the user's wildcards escaped, or null. */
    public function likePattern(): ?string
    {
        $search = trim((string) $this->validated('search'));

        return $search === '' ? null : '%'.addcslashes($search, '\\%_').'%';
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 25);
    }
}
