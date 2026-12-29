<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;

/**
 * Employee access is decided per project: a permission held on the
 * employee's current project, or company-wide. An employee without a project
 * is reachable only through company-wide grants.
 *
 * Reading is already limited by ProjectScope (out-of-scope records answer 404);
 * these checks add the per-action permission on top.
 */
final readonly class EmployeePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function view(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'employees.view', $employee->current_project_id);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'hr.edit', $employee->current_project_id);
    }

    public function delete(User $user, Employee $employee): bool
    {
        return $this->update($user, $employee);
    }

    /** May create an employee on, or transfer one to, this project. */
    public function createOn(User $user, Project $project): bool
    {
        return $this->holds($user, 'hr.edit', $project->id);
    }

    /** Read the HSE part: inductions, certificates, violations, incidents (hse.edit includes it). */
    public function viewHse(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'hse.view', $employee->current_project_id);
    }

    /** HSE part: inductions, certificates, violations (on the employee's current project). */
    public function editHse(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'hse.edit', $employee->current_project_id);
    }

    /** PPE given to the worker: the PPE role (ppe.view) or anyone who sees the HSE part. */
    public function viewPpe(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'ppe.view', $employee->current_project_id)
            || $this->viewHse($user, $employee);
    }

    /** Give PPE to the worker, or change it: only ppe.issue, same as the PPE pages and their menu links. */
    public function issuePpe(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'ppe.issue', $employee->current_project_id);
    }

    /** May record HSE data (an induction session, an incident) on this project. */
    public function recordHseOn(User $user, Project $project): bool
    {
        return $this->holds($user, 'hse.edit', $project->id);
    }

    public function viewSensitive(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'sensitive.view', $employee->current_project_id);
    }

    /** Helmet QR: issue a tag, or a new code for a lost helmet. */
    public function issueQr(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'qr.tags.add', $employee->current_project_id);
    }

    public function revokeQr(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'qr.tags.delete', $employee->current_project_id);
    }

    public function printQr(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'qr.tags.print', $employee->current_project_id);
    }

    /** Full emergency card after a helmet scan. */
    public function scanCard(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'qr.tags.scan', $employee->current_project_id);
    }

    /** Medical data, and the "medical alert" flag on the scan card. */
    public function viewMedical(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'medical.view', $employee->current_project_id);
    }

    /** Record screenings, diseases and the health register. */
    public function editMedical(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'medical.edit', $employee->current_project_id);
    }

    /** Fitness results and dates only (full medical access includes it). */
    public function viewMedicalSummary(User $user, Employee $employee): bool
    {
        return $this->viewMedical($user, $employee)
            || $this->holds($user, 'medical.summary', $employee->current_project_id);
    }

    private function holds(User $user, string $permission, ?int $projectId): bool
    {
        $effective = $this->permissions->for($user);

        return $projectId === null
            ? $effective->hasCompanyWide($permission)
            : $effective->has($permission, $projectId);
    }
}
