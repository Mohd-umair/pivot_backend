<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * Kind of sidebar menu row (menu_items.type).
 *   section: a heading such as "RECORDS"; not clickable, holds children
 *   group:   an expandable parent ("Admin" > Users, Roles ...); not clickable
 *   link:    a clickable item (Angular route or external URL)
 */
enum MenuItemType: string
{
    use HasValues;

    case Section = 'section';
    case Group = 'group';
    case Link = 'link';

    /** Sections and groups only make sense with at least one visible child. */
    public function isContainer(): bool
    {
        return $this !== self::Link;
    }
}
