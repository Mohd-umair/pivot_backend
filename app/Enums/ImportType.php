<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** What an import batch loads. */
enum ImportType: string
{
    use HasValues;

    case Employees = 'employees';
    case PpeItems = 'ppe_items';
    case PpeRegister = 'ppe_register';
}
