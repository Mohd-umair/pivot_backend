<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use App\Support\ProjectGroup;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Add (POST) or change (PUT/PATCH) a project; the form always sends every field. */
final class ProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $project = $this->project();

        return $user instanceof User
            && $user->can($project === null ? 'admin.projects.add' : 'admin.projects.edit')
            && ($project === null || $project->company_id === $user->company_id);
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'name', 'client', 'location_city'] as $field) {
            if (is_string($value = $this->input($field))) {
                // Same spelling as the ERP sync and the HR import, which match on code, then name.
                $value = Str::squish($value);
                $this->merge([$field => $field === 'code' ? mb_strtoupper($value) : $value]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Codes are unique in the table, deleted projects included.
            'code' => ['required', 'string', 'max:30', Rule::unique('projects', 'code')->ignore($this->project()?->id)],
            'name' => ['required', 'string', 'min:2', 'max:255', $this->nameIsFree(...)],
            'group' => ['required', Rule::in($this->project()?->is_head_office ? [ProjectGroup::DEPARTMENT] : ProjectGroup::ALL)],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            'client' => ['nullable', 'string', 'max:255'],
            'location_city' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', ...($this->filled('start_date') ? ['after_or_equal:start_date'] : [])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.unique' => 'This code is already used by another project.',
            'group.in' => $this->project()?->is_head_office ? 'Head Office is always a department.' : 'Choose Project or Department.',
            'end_date.after_or_equal' => 'The end date cannot be before the start date.',
        ];
    }

    /** @return array<string, mixed> */
    public function attributesToSave(): array
    {
        /** @var array<string, mixed> $values */
        $values = $this->safe()->except('group');

        return [...$values, 'kind' => $this->validated('group')];
    }

    /**
     * The ERP sync and the HR import find a project by its name too, so two
     * with one name would mix up their employees. An unchanged name passes:
     * imported rows may already share one.
     */
    private function nameIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var User $user */
        $user = $this->user();
        $project = $this->project();
        if (! is_string($value) || ($project !== null && mb_strtolower($project->name) === mb_strtolower($value))) {
            return;
        }

        $other = Project::query()
            ->where('company_id', $user->company_id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($value)])
            ->when($project, fn ($q) => $q->whereKeyNot($project?->id))
            ->first();
        if ($other !== null) {
            $fail("A project with this name already exists (code {$other->code}).");
        }
    }

    private function project(): ?Project
    {
        $project = $this->route('project');

        return $project instanceof Project ? $project : null;
    }
}
