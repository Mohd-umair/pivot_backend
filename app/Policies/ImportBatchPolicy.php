<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\ImportType;
use App\Models\ImportBatch;
use App\Models\User;

/**
 * The HR file touches every project, so importing needs employees.list.import granted
 * company-wide; a project-level grant is not enough. Batches of another
 * company answer 404.
 */
final readonly class ImportBatchPolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function run(User $user): bool
    {
        return $this->permissions->for($user)->hasCompanyWide('employees.list.import');
    }

    public function manage(User $user, ImportBatch $batch): bool
    {
        // Other import types (PPE items) have their own routes and permission.
        if ($batch->company_id !== $user->company_id || $batch->type !== ImportType::Employees) {
            abort(404);
        }

        return $this->run($user);
    }
}
