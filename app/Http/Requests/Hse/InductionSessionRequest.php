<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Enums\InductionType;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One induction session attended by many workers of one project
 * ("record induction" for the whole attendance sheet). Needs hse.edit on the
 * project; every worker must currently be on it.
 */
final class InductionSessionRequest extends FormRequest
{
    private ?Project $resolved = null;

    public function authorize(): bool
    {
        $user = $this->user();
        $project = $this->project();

        // Unknown project: let validation answer 422 instead of a bare 403.
        return $user instanceof User && ($project === null || $user->can('recordHseOn', [Employee::class, $project]));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => ['required', 'string', Rule::exists('projects', 'public_id')->whereNull('deleted_at')],
            'induction_type' => ['required', Rule::enum(InductionType::class)],
            'conducted_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.BusinessDate::today()],
            'conducted_by' => ['nullable', 'string', 'max:150'],
            'employees' => ['required', 'array', 'min:1', 'max:500'],
            'employees.*' => ['string', 'max:26', 'distinct'],
        ];
    }

    public function project(): ?Project
    {
        $id = $this->input('project');

        return $this->resolved ??= is_string($id) ? Project::query()->where('public_id', $id)->first() : null;
    }

    /** @return array{induction_type: string, conducted_on: string, conducted_by: string|null} */
    public function sessionDetails(): array
    {
        $by = $this->validated('conducted_by');

        return [
            'induction_type' => (string) $this->validated('induction_type'),
            'conducted_on' => (string) $this->validated('conducted_on'),
            'conducted_by' => is_string($by) && trim($by) !== '' ? trim($by) : null,
        ];
    }

    /** @return list<string> */
    public function employeeIds(): array
    {
        /** @var list<string> $ids */
        $ids = array_values((array) $this->validated('employees'));

        return $ids;
    }
}
