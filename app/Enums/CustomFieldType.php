<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Input type of an admin-defined field. */
enum CustomFieldType: string
{
    use HasValues;

    case Text = 'text';
    case Number = 'number';
    case Date = 'date';
    case Select = 'select';
    case YesNo = 'yes_no';
}
