<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Medical screening moments. */
enum ScreeningType: string
{
    use HasValues;

    case PreEmployment = 'pre_employment';
    case PostInduction = 'post_induction';
    case SiteSurveillance = 'site_surveillance';
}
