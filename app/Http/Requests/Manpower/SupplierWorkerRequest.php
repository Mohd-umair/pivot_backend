<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use App\Models\Employee;
use App\Models\Project;
use App\Models\SupplierWorker;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\SupplierWorkers;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Add a supplier worker (POST) or change one (PUT); the form always sends every
 * field. Moving a worker needs the permission on both projects.
 *
 * @phpstan-import-type WorkerData from SupplierWorkers
 */
final class SupplierWorkerRequest extends FormRequest
{
    private ?Project $project = null;

    public function authorize(ManpowerAccess $access): bool
    {
        /** @var User $user */
        $user = $this->user();
        $worker = $this->worker();
        $permission = $worker === null ? 'manpower.supplier-workers.add' : 'manpower.supplier-workers.edit';
        $this->project = $access->project($user, $this->string('project')->toString(), $permission);

        return $worker === null || ($worker->company_id === $user->company_id && $access->can($user, $permission, $worker->project_id));
    }

    protected function prepareForValidation(): void
    {
        foreach (['punch_no', 'name', 'supplier', 'trade'] as $field) {
            if (is_string($value = $this->input($field))) {
                $value = Str::squish($value);
                $this->merge([$field => $field === 'punch_no' ? mb_strtoupper($value) : $value]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'project' => ['required', 'string', $this->projectIsMine(...)],
            'punch_no' => ['required', 'string', 'regex:'.SupplierWorker::PUNCH_NO, $this->numberIsFree(...)],
            'name' => ['required', 'string', 'max:150'],
            'supplier' => ['required', 'string', 'max:150'],
            'trade' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['punch_no.regex' => 'Type the number the worker punches with. No spaces.'];
    }

    /** @return WorkerData */
    public function workerData(): array
    {
        /** @var Project $project */
        $project = $this->project;

        return [
            'punch_no' => (string) $this->validated('punch_no'),
            'name' => (string) $this->validated('name'),
            'supplier' => (string) $this->validated('supplier'),
            'trade' => $this->validated('trade') ?: null,
            'project_id' => $project->id,
            'is_active' => (bool) ($this->validated('is_active') ?? $this->worker()->is_active ?? true),
        ];
    }

    private function projectIsMine(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->project === null) {
            $fail('Choose a project you may set up.');
        }
    }

    private function numberIsFree(string $attribute, mixed $value, Closure $fail): void
    {
        /** @var User $user */
        $user = $this->user();
        if (! is_string($value)) {
            return;
        }
        if (Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $user->company_id)->where('employee_no', $value)->exists()) {
            $fail('This number is in the employee list, so this is not a supplier worker.');

            return;
        }
        $taken = SupplierWorker::query()->where('company_id', $user->company_id)->where('punch_no', $value)
            ->when($this->worker(), static fn ($q, SupplierWorker $w) => $q->whereKeyNot($w->id))->exists();
        if ($taken) {
            $fail('Another supplier worker already has this number.');
        }
    }

    private function worker(): ?SupplierWorker
    {
        $worker = $this->route('supplierWorker');

        return $worker instanceof SupplierWorker ? $worker : null;
    }
}
