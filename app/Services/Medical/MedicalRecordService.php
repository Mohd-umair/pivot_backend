<?php

declare(strict_types=1);

namespace App\Services\Medical;

use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;
use App\Models\EmployeeDisease;
use App\Models\HealthRegister;
use App\Models\MedicalScreening;

/**
 * The Medical part of an employee: screenings (filed under the project the
 * worker is on when screened), diseases and the one health register.
 * Observations and notes are encrypted by the models' casts.
 */
final readonly class MedicalRecordService
{
    /** @param array<string, mixed> $data validated screening fields */
    public function addScreening(Employee $employee, array $data): MedicalScreening
    {
        $projectId = $employee->current_project_id
            ?? throw new DomainRuleViolation('Assign the employee to a project before recording a screening.');

        return MedicalScreening::query()->create([...$data, 'employee_id' => $employee->id, 'project_id' => $projectId]);
    }

    /** @param array<string, mixed> $data */
    public function updateScreening(MedicalScreening $screening, array $data): MedicalScreening
    {
        $screening->update($data);

        return $screening;
    }

    public function deleteScreening(MedicalScreening $screening): void
    {
        $screening->delete();
    }

    /** @param array<string, mixed> $data validated disease fields (disease_type_id resolved) */
    public function addDisease(Employee $employee, array $data): EmployeeDisease
    {
        return EmployeeDisease::query()->create([...$data, 'employee_id' => $employee->id]);
    }

    /** @param array<string, mixed> $data */
    public function updateDisease(EmployeeDisease $disease, array $data): EmployeeDisease
    {
        $disease->update($data);

        return $disease;
    }

    public function deleteDisease(EmployeeDisease $disease): void
    {
        $disease->delete();
    }

    /**
     * Open or change the register. One row per employee for good (the column
     * is unique), so a soft-deleted one is restored rather than duplicated.
     *
     * @param  array{opened_on: string, kept_by?: string|null}  $data
     */
    public function saveRegister(Employee $employee, array $data): HealthRegister
    {
        $register = HealthRegister::withTrashed()->firstOrNew(['employee_id' => $employee->id]);
        if ($register->trashed()) {
            $register->restore();
        }
        $register->fill($data)->save();

        return $register;
    }
}
