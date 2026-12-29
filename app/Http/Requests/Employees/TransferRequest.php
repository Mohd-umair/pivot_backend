<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Transfer one employee (route {employee}) or many (body `employees`) to a
 * project. Needs employees.transfers.add on the destination; each employee's own project is
 * checked by the controller (needed there too).
 */
final class TransferRequest extends FormRequest
{
    private ?Project $target = null;

    public function authorize(): bool
    {
        $user = $this->user();
        $project = $this->target();

        return $user instanceof User && ($project === null || $user->can('employees.transfers.add', $project));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $bulk = ! $this->route('employee') instanceof Employee;

        return [
            'project' => ['required', 'string', Rule::exists('projects', 'public_id')->whereNull('deleted_at')],
            'date' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:+1 year'],
            'reason' => ['nullable', 'string', 'max:500'],
            'employees' => $bulk ? ['required', 'array', 'min:1', 'max:500'] : ['prohibited'],
            'employees.*' => ['string', 'max:26', 'distinct'],
        ];
    }

    public function target(): ?Project
    {
        $id = $this->input('project');

        return $this->target ??= is_string($id) ? Project::query()->where('public_id', $id)->first() : null;
    }

    public function transferDate(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->validated('date'));
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        return is_string($reason) && trim($reason) !== '' ? trim($reason) : null;
    }

    /** @return list<string> */
    public function employeeIds(): array
    {
        /** @var list<string> $ids */
        $ids = array_values((array) $this->validated('employees', []));

        return $ids;
    }
}
