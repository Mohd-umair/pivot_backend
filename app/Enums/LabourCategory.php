<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * What kind of work someone did. The five categories of the Daily Manpower
 * Allocation Report (form CC-LPR-TPL-003, sheet "Category - Code").
 */
enum LabourCategory: string
{
    use HasValues;

    case Direct = 'direct';
    case Indirect = 'indirect';
    case Rework = 'rework';
    case Missed = 'missed';
    case Others = 'others';

    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Direct Labor',
            self::Indirect => 'Indirect Labor',
            self::Rework => 'Rework',
            self::Missed => 'Missed Items',
            self::Others => 'Work on Behalf of Others',
        };
    }
}
