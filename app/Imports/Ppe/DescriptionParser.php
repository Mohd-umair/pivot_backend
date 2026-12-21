<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

use App\Enums\PpeCategory;

/**
 * Splits an ERP description such as "SAFETY SHOE FOR LABOUR - SIZE 42" into
 * item "Safety shoe", category Labour and size "42". Only used when the user
 * ticks "Take size and For from the description"; the preview shows the result.
 *
 * @phpstan-type Parsed array{item: string, size: string|null, category: PpeCategory|null}
 */
final class DescriptionParser
{
    /** Spelled-out sizes the ERP uses, to the short form the app uses. */
    private const array SIZE_WORDS = [
        'SMALL' => 'S', 'MEDIUM' => 'M', 'LARGE' => 'L',
        'XXXXL' => '4XL', 'XXXL' => '3XL', 'XXL' => 'XXL', '2XL' => 'XXL',
    ];

    private const string SIZE = '(\d{2}|[2-4]?X{0,4}L|S|M|SMALL|MEDIUM|LARGE)';

    /** @return Parsed */
    public static function parse(string $description): array
    {
        $text = strtoupper(trim(preg_replace('/\s+/u', ' ', str_replace(['–', '—'], '-', $description)) ?? ''));
        $size = null;
        $category = null;

        // "SIZE 42", "SIZE - XXL", "SIZE-40", "SIZE – L"
        if (preg_match('/\bSIZE\s*[-:]?\s*'.self::SIZE.'\b/', $text, $m) === 1) {
            $size = $m[1];
            $text = str_replace($m[0], ' ', $text);
        } elseif (preg_match('/\s-\s*'.self::SIZE.'$/', $text, $m) === 1) {
            // A size after a dash at the very end: "COVER ALL ... - MEDIUM", "SAFETY JACKET-SMALL"
            $size = $m[1];
            $text = substr($text, 0, -strlen($m[0]));
        } elseif (preg_match('/-'.self::SIZE.'$/', $text, $m) === 1) {
            $size = $m[1];
            $text = substr($text, 0, -strlen($m[0]));
        }

        // "FOR LABOUR", "FOR STAFF", "FOR ENGINEER(S)"
        if (preg_match('/\bFOR\s+(LABOURS?|STAFF|ENGINEERS?)\b/', $text, $m) === 1) {
            $category = match (true) {
                str_starts_with($m[1], 'LABOUR') => PpeCategory::Labour,
                $m[1] === 'STAFF' => PpeCategory::Staff,
                default => PpeCategory::Engineer,
            };
            $text = str_replace($m[0], ' ', $text);
        }

        $item = trim(preg_replace('/\s+/', ' ', $text) ?? '', " -");

        return [
            'item' => ucfirst(strtolower($item)),
            'size' => $size === null ? null : (self::SIZE_WORDS[$size] ?? $size),
            'category' => $category,
        ];
    }
}
