<?php

declare(strict_types=1);

namespace App\Http\Requests\Manpower;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Filters of the Supplier workers page (route: can:manpower.supplier-workers.view). */
final class SupplierWorkerListRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'project' => ['nullable', 'string', 'ulid'],
            'supplier' => ['nullable', 'string', 'ulid'],
            'status' => ['nullable', Rule::in(['active', 'left'])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ];
    }

    public function likePattern(): ?string
    {
        $search = trim((string) $this->validated('search'));

        return $search === '' ? null : '%'.addcslashes($search, '%_\\').'%';
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? 50);
    }
}
