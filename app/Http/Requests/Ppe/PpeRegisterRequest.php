<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Models\PpeItem;
use App\Models\PpeReason;
use App\Models\Project;
use App\Models\User;
use App\Services\Ppe\PpeRegister;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Filters of the PPE register and its Excel file. The user needs the permission
 * somewhere, and on the project when one is picked.
 *
 * @phpstan-import-type RegisterFilters from PpeRegister
 */
final class PpeRegisterRequest extends FormRequest
{
    /** @var array<string, Project|PpeItem|PpeReason|null> */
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
        return $this->routeIs('*.export') ? 'ppe.given.export' : 'ppe.given.view';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => ['nullable', 'string', 'ulid'],
            'item' => ['nullable', 'string', 'ulid'],
            'reason' => ['nullable', 'string', 'ulid'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'search' => ['nullable', 'string', 'max:100'],
            'deductions_only' => ['nullable', 'boolean'],
            'workers' => ['nullable', 'string', 'in:employees,subcontractors'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['to.after_or_equal' => 'The To date must be on or after the From date.'];
    }

    /** @return RegisterFilters */
    public function filters(): array
    {
        $from = $this->validated('from');
        $to = $this->validated('to');
        $search = $this->validated('search');

        return [
            'project_id' => $this->lookup(Project::class, 'project')?->id,
            // An unknown item or reason matches nothing rather than everything.
            'item_id' => $this->filled('item') ? ($this->lookup(PpeItem::class, 'item')?->id ?? -1) : null,
            'reason_id' => $this->filled('reason') ? ($this->lookup(PpeReason::class, 'reason')?->id ?? -1) : null,
            'from' => is_string($from) ? $from : null,
            'to' => is_string($to) ? $to : null,
            'search' => is_string($search) ? $search : null,
            'deductions_only' => $this->boolean('deductions_only'),
            'workers' => is_string($this->validated('workers')) ? (string) $this->validated('workers') : null,
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }

    /**
     * @template T of Project|PpeItem|PpeReason
     *
     * @param  class-string<T>  $model
     * @return T|null
     */
    private function lookup(string $model, string $key): Project|PpeItem|PpeReason|null
    {
        $id = $this->query($key);
        if (! is_string($id) || $id === '') {
            return null;
        }

        // Deleted ones too: old rows still name a removed item or reason.
        /** @var T|null */
        return $this->found[$key] ??= $model::query()->withTrashed()->where('public_id', $id)->first();
    }
}
