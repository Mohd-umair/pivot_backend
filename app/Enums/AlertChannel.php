<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Delivery channel: email or the in-app bell; others plug in behind a channel interface later. */
enum AlertChannel: string
{
    use HasValues;

    case Mail = 'mail';
    case InApp = 'in_app';

    /** As the admin reads it on the alert rules screen. */
    public function label(): string
    {
        return match ($this) {
            self::Mail => 'Email',
            self::InApp => 'In the app',
        };
    }
}
