<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Models\Employee;
use App\Models\Incident;
use App\Models\Project;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Record (POST) or change (PATCH) an incident and the workers involved.
 * Creating needs safety.incidents.add on the chosen project; changing needs
 * safety.incidents.edit on the incident's project, which cannot be moved. occurred_at is typed as local
 * Asia/Dubai time ("2026-12-15T08:30") and stored in UTC.
 */
final class IncidentRequest extends FormRequest
{
    private ?Project $resolved = null;

    /** @var array<string, int>|null workers' public id => internal id, visible to the user */
    private ?array $workers = null;

    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user instanceof User) {
            return false;
        }
        $incident = $this->incident();
        if ($incident !== null) {
            return $user->can('safety.incidents.edit', $incident);
        }
        $project = $this->project();

        return $project === null || $user->can('safety.incidents.add', $project);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $update = $this->incident() !== null;
        $required = $update ? 'sometimes' : 'required';

        return [
            'project' => $update ? ['prohibited'] : ['required', 'string', Rule::exists('projects', 'public_id')->whereNull('deleted_at')],
            'incident_type' => [$required, 'string', Rule::exists('incident_types', 'public_id')->whereNull('deleted_at')->where('is_active', true)],
            // Local time, like the value itself; a few minutes of slack for the user's clock.
            'occurred_at' => [$required, 'date_format:Y-m-d\TH:i', 'after:2000-01-01T00:00', 'before_or_equal:'.BusinessDate::now()->addMinutes(5)->format('Y-m-d\TH:i')],
            'report_no' => [
                'sometimes', 'nullable', 'string', 'max:50', 'regex:/^[A-Za-z0-9\-\/_. ]+$/',
                // Deleted incidents keep their number (soft delete): numbers are never reused.
                Rule::unique('incidents', 'report_no')->ignore($this->incident()?->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'employees' => [$required, 'array', 'min:1', 'max:100'],
            'employees.*.employee' => ['required', 'string', 'max:26', 'distinct'],
            'employees.*.injury_type' => ['nullable', 'string', Rule::exists('injury_types', 'public_id')->whereNull('deleted_at')],
            'employees.*.lost_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ];
    }

    public function messages(): array
    {
        return [
            'occurred_at.before_or_equal' => 'The date and time cannot be in the future.',
            'employees.required' => 'Add at least one worker involved.',
            'employees.min' => 'Add at least one worker involved.',
            'employees.*.employee.distinct' => 'A worker is listed twice.',
            'report_no.unique' => 'This report number is already used (possibly by a deleted incident).',
        ];
    }

    /**
     * Every worker must be one the user can see (ProjectScope).
     *
     * @return list<\Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || ! is_array($this->input('employees'))) {
                return;
            }
            $missing = array_diff($this->workerPublicIds(), array_keys($this->workers()));
            if ($missing !== []) {
                $validator->errors()->add('employees', count($missing).' of the workers were not found in your projects.');
            }
        }];
    }

    public function incident(): ?Incident
    {
        $incident = $this->route('incident');

        return $incident instanceof Incident ? $incident : null;
    }

    public function project(): ?Project
    {
        $id = $this->input('project');

        return $this->resolved ??= is_string($id) ? Project::query()->where('public_id', $id)->first() : null;
    }

    /** @return array<string, mixed> incident columns */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->safe()->except(['project', 'employees']);

        if (array_key_exists('incident_type', $data)) {
            $data['incident_type_id'] = (int) DB::table('incident_types')->where('public_id', $data['incident_type'])->value('id');
            unset($data['incident_type']);
        }
        if (isset($data['occurred_at']) && is_string($data['occurred_at'])) {
            $data['occurred_at'] = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['occurred_at'], (string) config('induction.timezone'))
                ?->utc()->toDateTimeString();
        }
        foreach (['description', 'report_no'] as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]) === '' ? null : trim($data[$field]);
            }
        }

        return $data;
    }

    /** @return list<array{employee_id: int, injury_type_id: int|null, lost_days: int}>|null null when not sent (PATCH) */
    public function involved(): ?array
    {
        if (! $this->has('employees')) {
            return null;
        }
        $injuries = DB::table('injury_types')->pluck('id', 'public_id');
        $workers = $this->workers();
        /** @var list<array{employee: string, injury_type?: string|null, lost_days?: int|null}> $lines */
        $lines = (array) $this->validated('employees');

        return array_map(static fn (array $line): array => [
            'employee_id' => $workers[$line['employee']],
            'injury_type_id' => isset($line['injury_type']) ? (int) $injuries[$line['injury_type']] : null,
            'lost_days' => (int) ($line['lost_days'] ?? 0),
        ], $lines);
    }

    /** @return list<string> */
    private function workerPublicIds(): array
    {
        $ids = [];
        foreach ((array) $this->input('employees') as $line) {
            if (is_array($line) && isset($line['employee']) && is_string($line['employee'])) {
                $ids[] = $line['employee'];
            }
        }

        return $ids;
    }

    /** @return array<string, int> */
    private function workers(): array
    {
        if ($this->workers === null) {
            /** @var array<string, int> $found */
            $found = Employee::query()->whereIn('public_id', $this->workerPublicIds())->pluck('id', 'public_id')->all();
            $this->workers = $found;
        }

        return $this->workers;
    }
}
