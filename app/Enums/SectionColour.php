<?php

declare(strict_types=1);

namespace App\Enums;

/** Colours a section of the organisation chart can have. The frontend holds the shades. */
enum SectionColour: string
{
    case Blue = 'blue';
    case Teal = 'teal';
    case Amber = 'amber';
    case Purple = 'purple';
    case Rose = 'rose';
    case Slate = 'slate';
}
