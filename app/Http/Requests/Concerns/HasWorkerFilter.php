<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Queries\WorkerFilter;

/**
 * Query string of the shared worker filters: employee_no, name and
 * position[] (public ids). Use inside a FormRequest and merge
 * workerFilterRules() into rules().
 */
trait HasWorkerFilter
{
    /** @return array<string, list<string>> */
    protected function workerFilterRules(): array
    {
        return [
            'employee_no' => ['nullable', 'string', 'max:50'],
            'name' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'array', 'max:100'],
            'position.*' => ['string', 'ulid'],
        ];
    }

    public function workerFilter(): WorkerFilter
    {
        /** @var list<string> $positions */
        $positions = array_values((array) ($this->validated('position') ?? []));

        return new WorkerFilter(
            $this->filterText('employee_no'),
            $this->filterText('name'),
            $positions,
        );
    }

    private function filterText(string $key): ?string
    {
        $value = $this->validated($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
