<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** PPE status from the source sheet. */
enum PpeIssueType: string
{
    use HasValues;

    case New = 'new';
    case Transferred = 'transferred';
}
