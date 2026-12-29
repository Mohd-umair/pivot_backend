<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Models\Project;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/** A project and a month: reading needs manpower.view, changing the permission of the request. */
abstract class MonthlyRequest extends FormRequest
{
    private ?Project $project = null;

    abstract protected function permissionToChange(): string;

    /** @return array<string, mixed> */
    abstract protected function changeRules(): array;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $this->project = $access->project($user, $this->string('project')->toString(), $this->isMethod('GET') ? ManpowerAccess::VIEW : $this->permissionToChange());

        return true; // an unknown project is a validation error
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->project === null) {
                    $fail($this->isMethod('GET') ? 'Choose a project whose attendance you may see.' : 'You may not do this for this project.');
                }
            }],
            'month' => ['required', 'date_format:Y-m', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && $value > substr(BusinessDate::today(), 0, 7)) {
                    $fail('This month has not come yet.');
                }
            }],
            ...($this->isMethod('GET') ? [] : $this->changeRules()),
        ];
    }

    public function project(): Project
    {
        /** @var Project */
        return $this->project;
    }

    public function month(): string
    {
        return $this->string('month')->toString();
    }
}
