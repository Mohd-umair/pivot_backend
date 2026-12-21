<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Who a PPE variant is meant for (ERP codes split items this way). NULL on a variant = anyone. */
enum PpeCategory: string
{
    use HasValues;

    case Labour = 'labour';
    case Staff = 'staff';
    case Engineer = 'engineer';
}