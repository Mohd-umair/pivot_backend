<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Delivery channel; email now, others plug in behind a channel interface later. */
enum AlertChannel: string
{
    use HasValues;

    case Mail = 'mail';
}
