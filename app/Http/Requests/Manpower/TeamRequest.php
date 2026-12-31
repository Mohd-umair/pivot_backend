<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Enums\LabourCategory;
use App\Models\Project;
use App\Models\ProjectZone;
use App\Models\User;
use App\Services\Manpower\ForemanTeam;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\TeamDays;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The foreman's own team: look at a day (GET), choose people (POST), take
 * them out (DELETE) or send the day to the engineer. Only today, yesterday and days that were sent back can be changed.
 */
final class TeamRequest extends FormRequest
{
    private ?Project $project = null;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $this->project = $access->project($user, $this->string('project')->toString(), $this->permission());

        return true; // an unknown project is a validation error
    }

    private function permission(): string
    {
        return match (true) {
            $this->isMethod('GET') => 'manpower.team.view',
            $this->routeIs('*.send') => 'manpower.team.send',
            default => 'manpower.team.edit',
        };
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'project' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->project === null) {
                    $fail('Choose a project where you have a team.');
                }
            }],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
        ];
        if ($this->isMethod('GET')) {
            return $rules;
        }

        $rules['date'][] = function (string $attribute, mixed $value, Closure $fail): void {
            /** @var User $user */
            $user = $this->user();
            if ($this->project !== null && is_string($value) && ($why = app(TeamDays::class)->closedBecause($user, $this->project, $value)) !== null) {
                $fail($why);
            }
        };
        if ($this->routeIs('*.send')) {
            return $rules;
        }
        $rules['people'] = ['required', 'array', 'max:300'];
        $rules['people.*'] = ['required', 'string', 'max:30', 'distinct'];
        if ($this->isMethod('DELETE')) {
            return [...$rules, 'later_too' => ['required', 'boolean']];
        }

        $last = rescue(fn (): string => CarbonImmutable::parse($this->string('date')->toString())
            ->addDays(ForemanTeam::MAX_DAYS - 1)->toDateString(), BusinessDate::today(), false);
        $zones = $this->project === null ? [] : ProjectZone::query()->where('project_id', $this->project->id)->where('is_active', true)->pluck('public_id')->all();

        return [
            ...$rules,
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:date', 'before_or_equal:'.$last],
            // Needed as soon as the project has zones.
            'zone' => [$zones === [] ? 'nullable' : 'required', 'string', Rule::in($zones)],
            'category' => ['required', Rule::enum(LabourCategory::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'until.before_or_equal' => 'Choose at most '.ForemanTeam::MAX_DAYS.' days.',
            'zone.required' => 'Choose the work area.',
            'zone.in' => 'Choose a work area of this project.',
            'people.required' => 'Choose at least one worker.',
            'people.max' => 'Choose at most 300 workers at a time.',
        ];
    }

    public function project(): Project
    {
        /** @var Project */
        return $this->project;
    }

    public function day(): string
    {
        return (string) $this->validated('date');
    }

    /** @return list<string> */
    public function people(): array
    {
        return array_values(array_map(strval(...), (array) $this->validated('people')));
    }

    public function zoneId(): ?int
    {
        $zone = $this->validated('zone');

        return $zone === null ? null : (int) ProjectZone::query()->where('public_id', $zone)->value('id');
    }
}
