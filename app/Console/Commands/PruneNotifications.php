<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Daily housekeeping (routes/console.php): in-app notifications older than
 * induction.alerts.keep_in_app_days are deleted, read or not, so the bell
 * and the table stay small. A new digest comes every morning anyway.
 */
#[Signature('notifications:prune')]
#[Description('Delete in-app notifications older than the keep period')]
final class PruneNotifications extends Command
{
    public function handle(): int
    {
        $days = max(1, (int) config('induction.alerts.keep_in_app_days', 60));
        $deleted = DatabaseNotification::query()->where('created_at', '<', now()->subDays($days))->delete();
        $this->info("Deleted {$deleted} notification(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
