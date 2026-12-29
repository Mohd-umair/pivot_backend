<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Employee;
use App\Models\User;

/**
 * Employee access is decided per project: a permission held on the
 * employee's current project, or company-wide. An employee without a project
 * is reachable only through company-wide grants.
 *
 * Reading is already limited by ProjectScope (out-of-scope records answer 404);
 * these checks add the per-action permission on top.
 *
 * New checks need no method here: a catalog permission can be asked on the
 * employee directly, Gate::authorize('employees.contacts.add', $employee)
 * (OwnedByProject). Methods are only for a rule of more than one permission,
 * and for the modules that still have the old permission names.
 */
final readonly class EmployeePolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    /** PPE given to the worker: the PPE role (ppe.view), or safety staff on the profile only. */
    public function viewPpe(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'ppe.view', $employee->current_project_id)
            || $this->holds($user, 'safety.worker-ppe.view', $employee->current_project_id);
    }

    /** Give PPE to the worker, or change it: only ppe.issue, same as the PPE pages and their menu links. */
    public function issuePpe(User $user, Employee $employee): bool
    {
        return $this->holds($user, 'ppe.issue', $employee->current_project_id);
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

    private function holds(User $user, string $permission, ?int $projectId): bool
    {
        $effective = $this->permissions->for($user);

        return $projectId === null
            ? $effective->hasCompanyWide($permission)
            : $effective->has($permission, $projectId);
    }
}
