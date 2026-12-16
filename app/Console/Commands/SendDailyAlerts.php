<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Alerts\AlertService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Scheduled every morning (routes/console.php). --dry-run lists who would
 * get what without sending anything.
 */
#[Signature('alerts:daily {--dry-run : List the digests without sending them}')]
#[Description('Send the daily compliance digests defined by the alert rules')]
final class SendDailyAlerts extends Command
{
    public function handle(AlertService $alerts): int
    {
        $today = CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
        $dryRun = (bool) $this->option('dry-run');

        $digests = $dryRun ? $alerts->plan($today) : $alerts->send($today);

        $this->table(
            ['Recipient', 'Channel', 'Scope', 'Items'],
            array_map(fn (array $p): array => [
                $p['user']->email,
                $p['channel']->value,
                $p['digest']->scope,
                implode(', ', array_map(
                    fn (string $event, int $count): string => "{$event}: {$count}",
                    array_keys($p['digest']->counts()),
                    $p['digest']->counts(),
                )),
            ], $digests),
        );

        $this->components->info(sprintf(
            '%s %d digest(s) for %s.',
            $dryRun ? 'Would send' : 'Queued',
            count($digests),
            $today->format('d-M-Y'),
        ));

        return self::SUCCESS;
    }
}
