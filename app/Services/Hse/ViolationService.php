<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Models\Employee;
use App\Models\HseViolation;
use App\Models\ViolationType;

/**
 * HSE violations of one worker. The number of warnings is a query, never a
 * stored counter. The warning level defaults to the violation type's.
 *
 * @phpstan-type ViolationData array{violation_type_id: int, occurred_on: string, warning_level?: string|null, description?: string|null, action_taken?: string|null, reported_by?: string|null}
 */
final readonly class ViolationService
{
    /** @param ViolationData $data */
    public function record(Employee $employee, array $data): HseViolation
    {
        $level = $data['warning_level'] ?? null;
        if ($level === null) {
            $level = ViolationType::withTrashed()->find($data['violation_type_id'])?->default_severity->value ?? 'verbal';
        }

        return HseViolation::query()->create([
            ...$data,
            'warning_level' => $level,
            'employee_id' => $employee->id,
            'project_id' => HseProject::of($employee),
        ]);
    }

    /** @param array<string, mixed> $data */
    public function update(HseViolation $violation, array $data): HseViolation
    {
        if (array_key_exists('warning_level', $data) && $data['warning_level'] === null) {
            unset($data['warning_level']);
        }
        $violation->update($data);

        return $violation;
    }

    public function delete(HseViolation $violation): void
    {
        $violation->delete();
    }
}
