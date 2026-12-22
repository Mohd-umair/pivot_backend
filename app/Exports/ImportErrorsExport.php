<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\WritesPlainText;
use App\Imports\Employees\ImportField;
use App\Models\ImportBatch;
use App\Models\ImportRowError;
use Generator;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * The error report: one line per problem with the row number, the reason and
 * the original values, so HR can fix the source file and import it again.
 */
final readonly class ImportErrorsExport implements FromGenerator, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithTitle
{
    use WritesPlainText;

    public function __construct(private ImportBatch $batch) {}

    public function generator(): Generator
    {
        foreach ($this->batch->rowErrors()->orderBy('row_no')->orderBy('id')->lazy(500) as $error) {
            /** @var ImportRowError $error */
            $data = $error->row_data ?? [];
            $row = [$error->row_no, $error->row_skipped ? 'Row not imported' : 'Imported without this value', $error->column, $error->message];
            foreach (ImportField::cases() as $field) {
                $row[] = $data[$field->value] ?? null;
            }
            yield $row;
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Row in file', 'Result', 'Column', 'Problem', ...array_map(fn (ImportField $f): string => $f->label(), ImportField::cases())];
    }

    public function title(): string
    {
        return 'Import errors';
    }
}
