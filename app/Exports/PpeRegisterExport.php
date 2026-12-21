<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Http\Resources\Ppe\PpeRegisterRow;
use App\Models\PpeIssueItem;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * The PPE register in the sites' paper form "Site PPE Register Summary"
 * (PR-029-01-F02): the form's header block on rows 1-4, its eleven columns
 * from row 6, then Valid until and Remarks. Document no, issue date and
 * revision come from config('induction.ppe_register').
 */
final readonly class PpeRegisterExport implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithCustomStartCell, WithEvents, WithHeadings, WithTitle
{
    private const array HEADINGS = [
        'Project No', 'Project Name', 'Tally No', 'Trade/ Position', 'Name', 'Date Issued',
        'PPE Description', 'Qty', 'Size', 'Deductions', 'Reason', 'Valid until', 'Remarks',
    ];

    private const int HEADING_ROW = 6;

    /** @param Builder<PpeIssueItem> $query sorted register rows (PpeRegister::query) */
    public function __construct(private Builder $query) {}

    public function generator(): Generator
    {
        // lazy() pages by offset and keeps the register's own sort.
        foreach ((clone $this->query)->lazy(1000) as $line) {
            /** @var PpeIssueItem $line */
            $issue = $line->issue;
            $employee = $issue->employee;

            yield [
                $issue->project?->code,
                $issue->project?->name,
                $employee?->employee_no ?? $issue->worker_id_no,
                $employee?->position?->title ?? ($issue->subcontractor !== null ? 'Subcontractor: '.$issue->subcontractor->name : null),
                $employee?->full_name ?? $issue->worker_name,
                SheetLayout::date($issue->issued_on),
                PpeRegisterRow::description($line),
                $line->qty,
                $line->size ?? $line->variant?->size,
                PpeRegisterRow::deduction($line),
                $issue->reason?->name,
                SheetLayout::date($line->expires_on),
                $issue->remarks,
            ];
        }
    }

    public function startCell(): string
    {
        return 'A'.self::HEADING_ROW;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return self::HEADINGS;
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [...SheetLayout::dateColumns([6, 12]), 'J' => '#,##0.00'];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([11, 22, 11, 22, 28, 13, 34, 6, 8, 11, 26, 13, 30]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => static function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                /** @var array{title: string, document_no: string, issue_date: string, revision: string} $form */
                $form = config('induction.ppe_register');

                // The form's header block, as on the paper register.
                $sheet->setCellValue('C1', $form['title']);
                $sheet->getStyle('C1')->getFont()->setBold(true)->setSize(14);
                foreach ([1 => ['Document No:', $form['document_no']], 2 => ['Issue Date:', $form['issue_date']], 3 => ['Revision:', $form['revision']], 4 => ["Rev'd:", "Appr'd:"]] as $row => [$label, $value]) {
                    $sheet->setCellValueExplicit("I{$row}", $label, DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("K{$row}", $value, DataType::TYPE_STRING);
                }
                $sheet->getStyle('I1:I4')->getFont()->setBold(true);

                $last = max(self::HEADING_ROW, $sheet->getHighestRow());
                $sheet->getStyle(self::HEADING_ROW.':'.self::HEADING_ROW)->getFont()->setBold(true);
                $sheet->freezePane('A'.(self::HEADING_ROW + 1));
                $sheet->setAutoFilter('A'.self::HEADING_ROW.':M'.$last);
                // Header block and column names on every printed page.
                $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, self::HEADING_ROW);
            },
        ];
    }

    public function title(): string
    {
        return 'PPE register';
    }
}
