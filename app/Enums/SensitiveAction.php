<?php

declare(strict_types=1);

namespace App\Enums;

/** Kinds of reads written to sensitive_access_logs. */
enum SensitiveAction: string
{
    case ViewSensitive = 'view_sensitive';
    case ViewMedical = 'view_medical';
    case QrScan = 'qr_scan';
    case Export = 'export';
    case DownloadFile = 'download_file';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
