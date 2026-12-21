<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

use App\Imports\Employees\ImportField;

/** The PPE item fields an Excel column can be mapped to on the import screen. */
enum PpeImportField: string
{
    case Item = 'item';
    case ErpItemCode = 'erp_item_code';
    case Unit = 'unit';
    case ValidityDays = 'validity_days';
    case Colour = 'colour';
    case Size = 'size';
    case Category = 'category';

    public function label(): string
    {
        return match ($this) {
            self::Item => 'Item name',
            self::ErpItemCode => 'ERP item code',
            self::Unit => 'Unit',
            self::ValidityDays => 'Validity (days)',
            self::Colour => 'Colour',
            self::Size => 'Size',
            self::Category => 'For (labour, staff, engineer)',
        };
    }

    /** @return list<string> normalised header texts that map to this field automatically */
    public function synonyms(): array
    {
        return match ($this) {
            self::Item => ['item', 'item name', 'description', 'ppe', 'ppe description', 'ppe item', 'name'],
            self::ErpItemCode => ['item code', 'erp code', 'erp item code', 'code'],
            self::Unit => ['unit', 'uom', 'unit of measure'],
            self::ValidityDays => ['validity', 'validity days', 'validity in days', 'life days'],
            self::Colour => ['colour', 'color'],
            self::Size => ['size'],
            self::Category => ['for', 'category', 'labour staff', 'type of worker'],
        };
    }

    /**
     * Suggested mapping: field => 0-based column index (null = not in the file).
     *
     * @param  array<int, string>  $headers
     * @return array<string, int|null>
     */
    public static function suggest(array $headers): array
    {
        $normalized = array_map(ImportField::normalizeHeader(...), $headers);
        $mapping = [];
        $used = [];
        foreach (self::cases() as $field) {
            $mapping[$field->value] = null;
            foreach ($field->synonyms() as $synonym) {
                $index = array_search($synonym, $normalized, true);
                if ($index !== false && ! in_array($index, $used, true)) {
                    $mapping[$field->value] = (int) $index;
                    $used[] = $index;
                    break;
                }
            }
        }

        return $mapping;
    }
}
