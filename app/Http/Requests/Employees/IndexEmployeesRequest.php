<?php

declare(strict_types=1);

namespace App\Http\Requests\Employees;

use App\Enums\ComplianceStatus;
use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Queries\EmployeeListQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Paging, sorting and filters of GET /employees (route already requires employees.list.view). */
final class IndexEmployeesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:200'],
            ...self::filterRules(),
        ];
    }

    /**
     * The list filters, shared with the Excel exports so "export with the
     * current filters" means exactly what the grid shows.
     *
     * @return array<string, mixed>
     */
    public static function filterRules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'project' => ['sometimes', 'array', 'max:50'],
            'project.*' => ['string', 'max:26'],
            'position' => ['sometimes', 'array', 'max:50'],
            'position.*' => ['string', 'max:26'],
            'contract_type' => ['sometimes', 'array'],
            'contract_type.*' => [Rule::enum(ContractType::class)],
            'status' => ['sometimes', 'array'],
            'status.*' => [Rule::enum(EmployeeStatus::class)],
            'compliance' => ['nullable', Rule::enum(ComplianceStatus::class)],
            'tag' => ['nullable', Rule::in(['none', 'unprinted', 'printed'])],
            'with_tag' => ['sometimes', 'boolean'],
            'sort' => ['nullable', Rule::in(EmployeeListQuery::SORTABLE)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 50);
    }
}
