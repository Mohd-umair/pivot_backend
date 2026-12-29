<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/**
 * The trade columns of the Daily Manpower Allocation Report (form
 * CC-LPR-TPL-003): five trades, and Other for the rest.
 */
enum LabourTrade: string
{
    use HasValues;

    case Carpenter = 'carpenter';
    case SteelFixer = 'steel_fixer';
    case Scaffolder = 'scaffolder';
    case Mason = 'mason';
    case Helper = 'helper';
    case Other = 'other';

    public function label(): string
    {
        return $this === self::SteelFixer ? 'Steel Fixer' : ucfirst($this->value);
    }

    /**
     * From a position ("MASON (BLOCK)-B") or a supplier worker's trade ("Block mason").
     * A charge hand is not one of the trade: the form has them under indirect labor.
     */
    public static function fromTitle(?string $title): self
    {
        $title = strtoupper($title ?? '');

        return match (true) {
            preg_match('/CHARGE\s?HAND/', $title) === 1 => self::Other,
            str_contains($title, 'HELPER'), preg_match('/\bLABOU?R(ER)?\b/', $title) === 1 => self::Helper,
            str_contains($title, 'CARPENTER') => self::Carpenter,
            preg_match('/STEEL\s?FIXER/', $title) === 1 => self::SteelFixer,
            str_contains($title, 'SCAFFOLDER') => self::Scaffolder,
            str_contains($title, 'MASON') => self::Mason,
            default => self::Other,
        };
    }
}
