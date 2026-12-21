<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Models\PpeIssueItem;

/** Values shared by the register list and its Excel file. */
final class PpeRegisterRow
{
    /** The issue's deduction on its first line, null on the others (so totals add up). */
    public static function deduction(PpeIssueItem $line): ?float
    {
        $amount = $line->issue->deduction_amount;

        return $amount === null || ! (bool) $line->getAttribute('first_of_issue') ? null : (float) $amount;
    }

    /** "Coveralls (Light blue, Labour, XL)" or just the item name. */
    public static function description(PpeIssueItem $line): string
    {
        $name = (string) $line->item?->name;
        $variant = $line->variant?->label();

        return $variant === null || $variant === 'Standard' ? $name : "{$name} ({$variant})";
    }
}
