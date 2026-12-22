<?php

declare(strict_types=1);

namespace App\Enums;

/** What started an ERP sync run. */
enum ErpSyncTrigger: string
{
    case Schedule = 'schedule';
    case Manual = 'manual';   // "Sync now" in the app
    case Console = 'console'; // php artisan erp:sync
}
