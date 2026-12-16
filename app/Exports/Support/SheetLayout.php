<?php

declare(strict_types=1);

namespace App\Exports\Support;

use BackedEnum;
use DateTimeInterface;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date;

/**
 * Shared look of every report sheet: bold, frozen header with a filter,
 * real Excel dates shown as dd-MMM-yyyy (the app's date format), and
 * enum values written as readable labels ("due_soon" -> "Due soon").
 */
final class SheetLayout
{
    public const string DATE_FORMAT = 'dd-mmm-yyyy';

    /** An Excel date serial, so the column sorts and filters as dates. */
    public static function date(?DateTimeInterface $date): ?float
    {
        return $date === null ? null : Date::dateTimeToExcel($date);
    }

    public static function label(BackedEnum|string|null $value): ?string
    {
        if ($value instanceof BackedEnum) {
            $value = (string) $value->value;
        }

        return $value === null || $value === '' ? null : ucfirst(str_replace('_', ' ', $value));
    }

    public static function yesNo(bool $value): string
    {
        return $value ? 'Yes' : 'No';
    }

    /**
     * Freeze the header row and switch on Excel's filter buttons.
     *
     * @return array<class-string, callable>
     */
    public static function events(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->freezePane('A2');
                $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
                $sheet->getStyle('1:1')->getFont()->setBold(true);
            },
        ];
    }

    /**
     * Column letter => date format for the given 1-based column numbers.
     *
     * @param  list<int>  $columns
     * @return array<string, string>
     */
    public static function dateColumns(array $columns): array
    {
        $out = [];
        foreach ($columns as $column) {
            $out[self::letter($column)] = self::DATE_FORMAT;
        }

        return $out;
    }

    /**
     * Same width for every column (auto-size would read all 12,000 rows twice).
     *
     * @param  list<int>  $widths
     * @return array<string, int>
     */
    public static function widths(array $widths): array
    {
        $out = [];
        foreach ($widths as $i => $width) {
            $out[self::letter($i + 1)] = $width;
        }

        return $out;
    }

    private static function letter(int $column): string
    {
        $letter = '';
        while ($column > 0) {
            $mod = ($column - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $column = intdiv($column - 1, 26);
        }

        return $letter;
    }
}
