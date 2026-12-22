<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Exports\Support\WritesPlainText;
use App\Imports\Ppe\PpeRegisterField;
use App\Models\ImportBatch;
use App\Models\ImportRowError;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * The rows of an old PPE register that could not be imported: the row number,
 * the problem and the values read, so the site can fix the file and import it again.
 */
final readonly class PpeRegisterImportErrorsExport implements FromGenerator, WithColumnWidths, WithEvents, WithCustomValueBinder, WithHeadings, WithTitle
{
    use WritesPlainText;

    public function __construct(private ImportBatch $batch) {}

    public function generator(): Generator
    {
        foreach ($this->batch->rowErrors()->orderBy('row_no')->orderBy('id')->lazy(500) as $error) {
            /** @var ImportRowError $error */
            $data = $error->row_data ?? [];
            $row = [$error->row_no, $error->message];
            foreach (PpeRegisterField::cases() as $field) {
                $row[] = $data[$field->value] ?? null;
            }
            yield $row;
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Row in file', 'Problem', ...array_map(fn (PpeRegisterField $f): string => $f->label(), PpeRegisterField::cases())];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([11, 60, 16, 24, 13, 30, 9, 8, 13, 28, 24]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'Rows not imported';
    }
}
