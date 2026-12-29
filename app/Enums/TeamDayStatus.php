<?php

declare(strict_types=1);

namespace App\Enums;

/** Where a foreman's team of one day stands. No row at all = not sent yet. */
enum TeamDayStatus: string
{
    case Sent = 'sent'; // waiting for the engineer
    case Approved = 'approved';
    case Returned = 'returned'; // back with the foreman

    /** The foreman cannot change the day while it is with the engineer or approved. */
    public function isLocked(): bool
    {
        return $this !== self::Returned;
    }
}
