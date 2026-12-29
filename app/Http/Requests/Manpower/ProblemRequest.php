<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Enums\CorrectionKind;
use App\Models\Project;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** The attendance problems of a project and day (GET), or how one is settled (POST). */
final class ProblemRequest extends FormRequest
{
    private ?Project $project = null;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $this->project = $access->project($user, $this->string('project')->toString(), $this->isMethod('GET') ? 'manpower.issues.view' : 'manpower.issues.add');

        return true; // an unknown project is a validation error
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'project' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->project === null) {
                    $fail('Choose a project whose attendance you may correct.');
                }
            }],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
        ];
        if ($this->isMethod('GET')) {
            return $rules;
        }

        return [
            ...$rules,
            'punch_no' => ['required', 'string', 'max:30'],
            'kind' => ['required', Rule::enum(CorrectionKind::class)],
            'in' => ['nullable', 'required_if:kind,times', 'date_format:H:i'],
            'out' => ['nullable', 'required_if:kind,times', 'date_format:H:i', 'different:in'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ($times = $this->times()) !== null && $times[1]->isFuture()) {
                $validator->errors()->add('out', 'This time has not come yet.');
            }
        }];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'in.required_if' => 'Enter the time in.',
            'out.required_if' => 'Enter the time out.',
            'out.different' => 'The time out must differ from the time in.',
            'reason.required' => 'Write the reason.',
        ];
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

    /** @return array{CarbonImmutable, CarbonImmutable}|null in and out in UTC; an out before the in is on the next day */
    public function times(): ?array
    {
        if ($this->input('kind') !== CorrectionKind::Times->value) {
            return null;
        }
        $zone = (string) config('induction.timezone');
        $in = CarbonImmutable::parse("{$this->day()} {$this->string('in')}", $zone);
        $out = CarbonImmutable::parse("{$this->day()} {$this->string('out')}", $zone);

        return [$in->utc(), ($out <= $in ? $out->addDay() : $out)->utc()];
    }
}
