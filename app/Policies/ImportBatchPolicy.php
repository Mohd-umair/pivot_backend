<?php

declare(strict_types=1);

namespace App\Policies;

use App\Contracts\Auth\PermissionResolver;
use App\Models\ImportBatch;
use App\Models\User;

/**
 * The HR file touches every project, so importing needs import.run granted
 * company-wide; a project-level grant is not enough. Batches of another
 * company answer 404.
 */
final readonly class ImportBatchPolicy
{
    public function __construct(private PermissionResolver $permissions) {}

    public function run(User $user): bool
    {
        return $this->permissions->for($user)->hasCompanyWide('import.run');
    }

    public function manage(User $user, ImportBatch $batch): bool
    {
        if ($batch->company_id !== $user->company_id) {
            abort(404);
        }

        return $this->run($user);
    }
}
