<?php

declare(strict_types=1);

namespace App\Enums;

/** Where a section of the organisation chart stands: in the row above the towers, or in the row below them. */
enum SectionRow: string
{
    case Above = 'above';
    case Below = 'below';
}
