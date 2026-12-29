<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Support\SheetLayout;
use App\Exports\Support\WritesPlainText;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/** One printable sheet of the Daily Manpower Report: lines at the top, a table, and bold total rows. */
final readonly class ManpowerSheet implements FromArray, WithColumnWidths, WithCustomValueBinder, WithEvents, WithTitle
{
    use WritesPlainText;

    /**
     * @param  list<string>  $lines  the title first
     * @param  list<list<string|null>>  $headings  one or two rows
     * @param  list<int>  $widths
     * @param  list<list<int|float|string|null>>  $rows
     * @param  list<list<int|float|string|null>>  $totals
     * @param  int  $pairsFrom  1-based column of the first heading that covers two columns; 0 = none
     */
    public function __construct(
        private string $title,
        private array $lines,
        private array $headings,
        private array $widths,
        private array $rows,
        private array $totals = [],
        private int $pairsFrom = 0,
    ) {}

    /** @return list<list<int|float|string|null>> */
    public function array(): array
    {
        return [...array_map(static fn (string $l): array => [$l], $this->lines), [null], ...$this->headings, ...$this->rows, ...$this->totals];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths($this->widths);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        $head = count($this->lines) + 2;
        $body = $head + count($this->headings);
        $end = $body + count($this->rows) + count($this->totals) - 1;
        $total = $end - count($this->totals) + 1;
        $last = Coordinate::stringFromColumnIndex(count($this->widths));

        return [AfterSheet::class => function (AfterSheet $event) use ($head, $body, $end, $total, $last): void {
            $sheet = $event->sheet->getDelegate();
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

            $style = $sheet->getStyle("A{$head}:{$last}".($body - 1));
            $style->getFont()->setBold(true);
            $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DCE6F1');
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
            $sheet->getStyle("A{$head}:{$last}".max($end, $body - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
            if ($end >= $body) {
                $sheet->getStyle("A{$body}:{$last}{$end}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            }
            if ($this->totals !== []) {
                $sheet->getStyle("A{$total}:{$last}{$end}")->getFont()->setBold(true);
            }
            if ($this->pairsFrom > 0) {
                for ($c = $this->pairsFrom; $c <= count($this->widths); $c += 2) {
                    $sheet->mergeCells([$c, $head, $c + 1, $head]);
                }
                for ($c = 1; $c < $this->pairsFrom; $c++) {
                    $sheet->mergeCells([$c, $head, $c, $body - 1]);
                }
            }

            $sheet->freezePane("A{$body}");
            $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0)
                ->setRowsToRepeatAtTopByStartAndEnd($head, $body - 1);
        }];
    }

    public function title(): string
    {
        return $this->title;
    }
}
