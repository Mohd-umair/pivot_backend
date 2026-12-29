<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Http\Requests\Hse\PpeIssueRequest;
use App\Models\PpeIssue;
use App\Models\Project;
use App\Models\User;
use Illuminate\Validation\Validator;

/**
 * PPE for a subcontractor worker: the project, the subcontractor company (by
 * name; a new name adds the company), the worker's name and ID / tally no,
 * plus everything PPE for an employee has (date, reason, deduction, lines).
 * Needs ppe.subcontractors.add / edit on the project. No "still valid" check: these
 * workers have no PPE history to compare with.
 */
final class SubcontractorPpeIssueRequest extends PpeIssueRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $issue = $this->route('ppeIssue');
        $projectId = $issue instanceof PpeIssue
            ? $issue->project_id
            : Project::query()->where('public_id', (string) $this->input('project'))->value('id');

        if ($projectId === null) {
            // No or unknown project on create: validation says so, for a user who may add at all.
            return ! $issue instanceof PpeIssue && $user->can('ppe.subcontractors.add');
        }

        return $user->can($this->permission(), (int) $projectId);
    }

    protected function permission(): string
    {
        return $this->isUpdate() ? 'ppe.subcontractors.edit' : 'ppe.subcontractors.add';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['issue_type'], $rules['give_anyway']);

        return [
            ...$rules,
            'project' => [$this->isUpdate() ? 'prohibited' : 'required', 'string', 'exists:projects,public_id,deleted_at,NULL'],
            'subcontractor' => [$this->required(), 'string', 'max:150'],
            'worker_name' => [$this->required(), 'string', 'max:150'],
            'worker_id_no' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            ...parent::messages(),
            'subcontractor.required' => 'Type the subcontractor company.',
            'worker_name.required' => 'Type the worker\'s name.',
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $this->checkDeduction($validator);
            }
        }];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = parent::payload();
        unset($data['project']);
        if (! $this->isUpdate()) {
            $data['issue_type'] = 'new';
        }

        return $data;
    }

    public function projectId(): int
    {
        return (int) Project::query()->where('public_id', (string) $this->validated('project'))->value('id');
    }
}
