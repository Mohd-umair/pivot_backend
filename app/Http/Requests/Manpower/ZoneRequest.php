<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Models\Project;
use App\Models\ProjectZone;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** Add a zone to a project (POST), or change it (PUT). */
final class ZoneRequest extends FormRequest
{
    private ?Project $project = null;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $zone = $this->zone();
        if ($zone !== null) {
            $this->project = $zone->project;

            return $access->can($user, 'manpower.zones.edit', $zone->project_id);
        }
        $this->project = $access->project($user, $this->string('project')->toString(), 'manpower.zones.add');

        return true; // an unknown project is a validation error
    }

    protected function prepareForValidation(): void
    {
        if (is_string($name = $this->input('name'))) {
            $this->merge(['name' => Str::squish($name)]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => [$this->zone() === null ? 'required' : 'exclude', 'string', $this->projectIsMine(...)],
            'name' => ['required', 'string', 'max:100', $this->nameIsFree(...)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array{project_id: int, name: string, is_active: bool} */
    public function attributesToSave(): array
    {
        /** @var Project $project */
        $project = $this->project;

        return [
            'project_id' => $project->id,
            'name' => (string) $this->validated('name'),
            'is_active' => (bool) ($this->validated('is_active') ?? $this->zone()->is_active ?? true),
        ];
    }

    private function projectIsMine(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->project === null) {
            $fail('Choose a project you may set up.');
        }
    }

    private function nameIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        $taken = $this->project !== null && is_string($value) && ProjectZone::query()
            ->where('project_id', $this->project->id)->whereRaw('lower(name) = ?', [mb_strtolower($value)])
            ->when($this->zone(), static fn ($q, ProjectZone $z) => $q->whereKeyNot($z->id))->exists();
        if ($taken) {
            $fail('This project already has a zone with this name.');
        }
    }

    private function zone(): ?ProjectZone
    {
        $zone = $this->route('zone');

        return $zone instanceof ProjectZone ? $zone : null;
    }
}
