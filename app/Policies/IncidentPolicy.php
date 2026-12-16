<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Incident;
use App\Models\User;

/**
 * Incidents belong to a project: anyone who may view employees there may read
 * them; hse.edit on that project is needed to record, change or delete one.
 */
final readonly class IncidentPolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function view(User $user, Incident $incident): bool
    {
        return $this->permissions->for($user)->has('employees.view', $incident->project_id);
    }

    public function update(User $user, Incident $incident): bool
    {
        return $this->permissions->for($user)->has('hse.edit', $incident->project_id);
    }

    public function delete(User $user, Incident $incident): bool
    {
        return $this->update($user, $incident);
    }
}
