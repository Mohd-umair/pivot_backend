<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Contracts\Auth\PermissionResolver;
use App\Models\User;

/**
 * Which part of the dashboard a user sees, and for which projects: null =
 * all projects, [] = not at all. The only place that ties a dashboard part to
 * its permission, so the totals and the lists always agree.
 */
final readonly class DashboardAccess
{
    public function __construct(private PermissionResolver $permissions) {}

    /**
     * Inductions and refreshers.
     *
     * @return list<int>|null
     */
    public function inductions(User $user, ?int $projectId): ?array
    {
        return $this->permissions->for($user)->projectIdsWithin($projectId, 'safety.inductions.view');
    }

    /** @return list<int>|null */
    public function certificates(User $user, ?int $projectId): ?array
    {
        return $this->permissions->for($user)->projectIdsWithin($projectId, 'safety.certificates.view');
    }

    /**
     * ID document expiries: whoever may see the ID numbers or keeps the documents up to date.
     *
     * @return list<int>|null
     */
    public function identityDocuments(User $user, ?int $projectId): ?array
    {
        return $this->permissions->for($user)->projectIdsWithin($projectId, 'employees.documents.reveal', 'employees.documents.edit');
    }

    /**
     * Workers waiting for a screening (same right as the medical worklist).
     *
     * @return list<int>|null
     */
    public function medical(User $user, ?int $projectId): ?array
    {
        return $this->permissions->for($user)->projectIdsWithin($projectId, 'medical.screenings.view');
    }

    /**
     * Expired and expiring PPE (same right as the Expiring PPE page).
     *
     * @return list<int>|null
     */
    public function ppe(User $user, ?int $projectId): ?array
    {
        return $this->permissions->for($user)->projectIdsWithin($projectId, 'ppe.reports.view');
    }
}
