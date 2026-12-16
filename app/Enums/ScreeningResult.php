<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Fitness-for-work outcome of a screening. */
enum ScreeningResult: string
{
    use HasValues;

    case Fit = 'fit';
    case FitWithRestrictions = 'fit_with_restrictions';
    case Unfit = 'unfit';
}
