<?php

declare(strict_types=1);

namespace App\Enums;

/** Lifecycle status of a project. */
enum ProjectStatus: string
{
    case Active = 'active';
    case OnHold = 'on_hold';
    case Closed = 'closed';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
