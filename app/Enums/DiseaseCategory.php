<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Disease classification. */
enum DiseaseCategory: string
{
    use HasValues;

    case Chronic = 'chronic';
    case Occupational = 'occupational';
}
