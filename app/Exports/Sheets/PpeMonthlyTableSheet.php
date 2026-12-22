<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Support\SheetLayout;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/** A small table of the monthly PPE report, with a bold total row at the end. */
final readonly class PpeMonthlyTableSheet implements FromArray, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    /**
     * @param  list<string>  $headings
     * @param  list<int>  $widths
     * @param  list<list<int|float|string|null>>  $rows
     * @param  list<int|float|string|null>  $total
     */
    public function __construct(
        private string $title,
        private array $headings,
        private array $widths,
        private array $rows,
        private array $total,
    ) {}

    /** @return list<list<int|float|string|null>> */
    public function array(): array
    {
        return [...$this->rows, $this->total];
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->headings;
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths($this->widths);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        $layout = SheetLayout::events()[AfterSheet::class];
        $totalRow = count($this->rows) + 2;

        return [
            AfterSheet::class => static function (AfterSheet $event) use ($layout, $totalRow): void {
                $layout($event);
                $event->sheet->getDelegate()->getStyle("{$totalRow}:{$totalRow}")->getFont()->setBold(true);
            },
        ];
    }

    public function title(): string
    {
        return $this->title;
    }
}
