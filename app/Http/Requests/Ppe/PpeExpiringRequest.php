<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Models\PpeItem;
use App\Models\Project;
use App\Models\User;
use App\Services\Ppe\PpeExpiring;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters of the Expiring PPE page and its Excel file. The user needs
 * the permission somewhere, and on the project when one is picked.
 *
 * @phpstan-import-type ExpiringFilters from PpeExpiring
 */
final class PpeExpiringRequest extends FormRequest
{
    /** @var array<string, Project|PpeItem|null> */
    private array $found = [];

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $project = $this->lookup(Project::class, 'project');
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
            'project' => ['nullable', 'string', 'ulid'],
            'item' => ['nullable', 'string', 'ulid'],
            'status' => ['nullable', 'string', 'in:'.PpeExpiring::EXPIRED.','.PpeExpiring::DUE_SOON],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    /** @return ExpiringFilters */
    public function filters(): array
    {
        $status = $this->validated('status');
        $search = $this->validated('search');
        $days = $this->validated('days');

        return [
            'project_id' => $this->lookup(Project::class, 'project')?->id,
            // An unknown item matches nothing rather than everything.
            'item_id' => $this->filled('item') ? ($this->lookup(PpeItem::class, 'item')?->id ?? -1) : null,
            'status' => is_string($status) ? $status : null,
            'days' => $days === null ? null : (int) $days,
            'search' => is_string($search) ? $search : null,
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }

    /**
     * @template T of Project|PpeItem
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    private function lookup(string $model, string $key): Project|PpeItem|null
    {
        $id = $this->query($key);
        if (! is_string($id) || $id === '') {
            return null;
        }

        /** @var T|null */
        return $this->found[$key] ??= $model::query()->withTrashed()->where('public_id', $id)->first();
    }
}
