<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;
use Carbon\CarbonImmutable;

/**
 * Valid / Due soon / Overdue / Missing for any dated obligation (induction
 * refresher, certificate or ID expiry). Shown ALWAYS with icon + label.
 */
enum ComplianceStatus: string
{
    use HasValues;

    case Valid = 'valid';
    case DueSoon = 'due_soon';
    case Overdue = 'overdue';
    case Missing = 'missing';

    /**
     * No date = Missing; before today = Overdue; today up to and including
     * $dueSoonDays ahead = Due soon; later = Valid.
     */
    public static function fromDueDate(?CarbonImmutable $due, CarbonImmutable $today, int $dueSoonDays): self
    {
        if ($due === null) {
            return self::Missing;
        }

        $due = $due->startOfDay();
        $today = $today->startOfDay();

        if ($due->lessThan($today)) {
            return self::Overdue;
        }

        return $today->diffInDays($due) <= $dueSoonDays ? self::DueSoon : self::Valid;
    }
}
