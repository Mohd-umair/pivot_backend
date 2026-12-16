<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Disciplinary level of an HSE violation. */
enum WarningLevel: string
{
    use HasValues;

    case Verbal = 'verbal';
    case Written = 'written';
    case Final = 'final';
}
