<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Why an induction was given. */
enum InductionType: string
{
    use HasValues;

    case Initial = 'initial';
    case Transfer = 'transfer';
    case Refresher = 'refresher';
}
