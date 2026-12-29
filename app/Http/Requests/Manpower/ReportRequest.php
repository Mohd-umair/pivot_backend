<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Models\Project;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** The manpower report of a project and day (GET), or the confirmation of its absent list (POST). */
final class ReportRequest extends FormRequest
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
            $this->routeIs('*.export') => 'manpower.report.export',
            $this->routeIs('*.absent') => 'manpower.absent.view',
            $this->routeIs('*.confirm') => 'manpower.absent.confirm',
            default => 'manpower.report.view',
        };
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $get = $this->isMethod('GET');
        $rules = [
            'project' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                if ($this->project === null) {
                    $fail($get ? 'Choose a project whose attendance you may see.' : 'You may not confirm the absent list of this project.');
                }
            }],
            // Today is not over yet, so its absent list cannot be confirmed.
            'date' => ['required', 'date_format:Y-m-d', $get ? 'before_or_equal:'.BusinessDate::today() : 'before:'.BusinessDate::today()],
        ];

        return $get ? $rules : [...$rules, 'people' => ['required', 'integer', 'min:0']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['date.before' => 'The day must be over before its absent list can be confirmed.'];
    }

    public function project(): Project
    {
        /** @var Project */
        return $this->project;
    }

    public function day(): string
    {
        return $this->string('date')->toString();
    }
}
