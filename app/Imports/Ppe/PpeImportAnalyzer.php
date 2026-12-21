<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

use App\Enums\PpeCategory;

/**
 * Turns the sheet rows under the header into clean PPE rows using the user's
 * column mapping, and lists the rows that cannot be used (with the reason).
 * Reads only: nothing is saved here.
 *
 * @phpstan-type PpeRow array{row: int, item: string, erp_item_code: string|null, unit: string|null, validity_days: int|null, colour: string|null, size: string|null, category: PpeCategory|null}
 * @phpstan-type RowError array{row: int, message: string}
 */
final class PpeImportAnalyzer
{
    private const array UNITS = [
        'NOS' => 'NOS', 'NO' => 'NOS', 'PCS' => 'NOS', 'PC' => 'NOS', 'PIECE' => 'NOS', 'PIECES' => 'NOS', 'EA' => 'NOS', 'EACH' => 'NOS',
        'PAIR' => 'PAIR', 'PAIRS' => 'PAIR', 'PR' => 'PAIR',
        'CTN' => 'CTN', 'CARTON' => 'CTN', 'CARTONS' => 'CTN',
        'BOX' => 'BOX', 'BOXES' => 'BOX',
    ];

    /**
     * @param  array<int, list<string>>  $rows  1-based row number => cells
     * @param  array<string, int|null>  $mapping  field => 0-based column (null = not in file)
     * @return array{rows: list<PpeRow>, errors: list<RowError>}
     */
    public function analyse(array $rows, int $headerRow, array $mapping, bool $parseDescription): array
    {
        $cell = function (array $cells, PpeImportField $field) use ($mapping): ?string {
            $column = $mapping[$field->value] ?? null;
            $value = $column === null ? '' : ($cells[$column] ?? '');

            return $value === '' ? null : $value;
        };

        $out = [];
        $errors = [];
        $seenCodes = [];
        foreach ($rows as $no => $cells) {
            if ($no <= $headerRow) {
                continue;
            }
            $item = $cell($cells, PpeImportField::Item);
            if ($item === null) {
                $errors[] = ['row' => $no, 'message' => 'No item name.'];

                continue;
            }

            $size = $cell($cells, PpeImportField::Size);
            $category = null;
            $categoryText = $cell($cells, PpeImportField::Category);
            if ($categoryText !== null && ! in_array(strtolower($categoryText), ['any', 'anyone', 'all', '-'], true)) {
                $category = self::category($categoryText);
                if ($category === null) {
                    $errors[] = ['row' => $no, 'message' => "\"{$categoryText}\" is not labour, staff or engineer."];

                    continue;
                }
            }
            if ($parseDescription) {
                $parsed = DescriptionParser::parse($item);
                $item = $parsed['item'];
                $size ??= $parsed['size'];
                $category ??= $parsed['category'];
            }

            $unit = null;
            $unitText = $cell($cells, PpeImportField::Unit);
            if ($unitText !== null) {
                $unit = self::UNITS[strtoupper(rtrim($unitText, '.'))] ?? null;
                if ($unit === null) {
                    $errors[] = ['row' => $no, 'message' => "Unit \"{$unitText}\" is not pieces, pairs, cartons or boxes."];

                    continue;
                }
            }

            $validity = null;
            $validityText = $cell($cells, PpeImportField::ValidityDays);
            if ($validityText !== null) {
                if (! ctype_digit($validityText) || (int) $validityText < 1 || (int) $validityText > 3650) {
                    $errors[] = ['row' => $no, 'message' => "Validity \"{$validityText}\" must be a number of days from 1 to 3650."];

                    continue;
                }
                $validity = (int) $validityText;
            }

            $code = $cell($cells, PpeImportField::ErpItemCode);
            if ($code !== null) {
                if (mb_strlen($code) > 20) {
                    $errors[] = ['row' => $no, 'message' => 'The ERP item code is longer than 20 characters.'];

                    continue;
                }
                if (isset($seenCodes[$code])) {
                    $errors[] = ['row' => $no, 'message' => "ERP item code {$code} is already on row {$seenCodes[$code]}."];

                    continue;
                }
                $seenCodes[$code] = $no;
            }

            $out[] = [
                'row' => $no,
                'item' => mb_substr($item, 0, 150),
                'erp_item_code' => $code,
                'unit' => $unit,
                'validity_days' => $validity,
                'colour' => self::cut($cell($cells, PpeImportField::Colour), 30),
                'size' => self::cut($size, 10),
                'category' => $category,
            ];
        }

        return ['rows' => $out, 'errors' => $errors];
    }

    private static function category(string $text): ?PpeCategory
    {
        $t = strtolower($text);

        return match (true) {
            str_starts_with($t, 'lab') => PpeCategory::Labour,
            str_starts_with($t, 'staff') => PpeCategory::Staff,
            str_starts_with($t, 'eng') => PpeCategory::Engineer,
            default => null,
        };
    }

    private static function cut(?string $value, int $max): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $max);
    }
}
