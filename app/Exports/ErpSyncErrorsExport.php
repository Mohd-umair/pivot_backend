<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Exports\Support\WritesPlainText;
use App\Models\ErpSyncError;
use Generator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Admin > ERP sync > Problems as an Excel file: every problem of one sync that
 * matches the search on screen (not only the page shown), so the team can fix
 * them in the ERP. Same columns and wording as the screen.
 */
final readonly class ErpSyncErrorsExport implements FromGenerator, WithColumnWidths, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    use WritesPlainText;

    /** @param HasMany<ErpSyncError, \App\Models\ErpSyncRun> $errors */
    public function __construct(private HasMany $errors) {}

    public function generator(): Generator
    {
        foreach ($this->errors->lazyById(500) as $error) {
            /** @var ErpSyncError $error */
            yield [
                $error->employee_no,
                $error->field,
                $error->message,
                $error->row_skipped ? 'Not saved' : 'Saved without this value',
            ];
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Employee no', 'Field', 'Problem', 'Result'];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([14, 20, 70, 24]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'Problems';
    }
}
