<?php

declare(strict_types=1);

namespace App\Enums;

/** Where an ERP sync run stands. */
enum ErpSyncStatus: string
{
    case Queued = 'queued';
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function isOpen(): bool
    {
        return $this === self::Queued || $this === self::Running;
    }
}
