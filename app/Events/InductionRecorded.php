<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Induction;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An induction (initial, transfer or refresher) was recorded for one worker.
 * A session for many workers fires one event per worker. Listeners should be queued.
 */
final class InductionRecorded
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Induction $induction) {}
}
