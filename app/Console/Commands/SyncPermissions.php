<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Auth\PermissionSynchronizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('permissions:sync {--prune : Delete permissions that are no longer in config/permissions.php}')]
#[Description('Sync the permission catalog (config/permissions.php) into the database. Run on every deploy.')]
final class SyncPermissions extends Command
{
    public function handle(PermissionSynchronizer $synchronizer): int
    {
        $result = $synchronizer->sync((bool) $this->option('prune'));

        $this->components->info(sprintf(
            'Permissions synced: %d created, %d updated.',
            count($result['created']),
            count($result['updated']),
        ));

        foreach ($result['created'] as $name) {
            $this->components->twoColumnDetail($name, '<fg=green>created</>');
        }

        if ($result['orphaned'] !== []) {
            $verb = $result['pruned'] ? 'deleted' : 'not in catalog (use --prune to delete)';
            foreach ($result['orphaned'] as $name) {
                $this->components->twoColumnDetail($name, "<fg=yellow>{$verb}</>");
            }
        }

        return self::SUCCESS;
    }
}
