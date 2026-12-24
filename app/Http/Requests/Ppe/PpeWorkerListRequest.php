<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Enums\ContractType;
use App\Http\Requests\Concerns\HasWorkerFilter;
use App\Models\User;
use App\Services\Ppe\PpeRegister;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Paging and filters of the workers to give PPE to. Needs ppe.issue or hse.edit on some project. */
final class PpeWorkerListRequest extends FormRequest
{
    use HasWorkerFilter;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && app(PpeRegister::class)->canIssue($user);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'project' => ['nullable', 'string', 'max:26'],
            'contract_type' => ['nullable', Rule::enum(ContractType::class)],
            ...$this->workerFilterRules(),
        ];
    }

    /** @return array{project: string|null, contract_type: string|null} */
    public function filters(): array
    {
        $project = $this->validated('project');
        $type = $this->validated('contract_type');

        return [
            'project' => is_string($project) && $project !== '' ? $project : null,
            'contract_type' => is_string($type) && $type !== '' ? $type : null,
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 25);
    }
}
