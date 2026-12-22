<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Sheets\PpeDeductionsSheet;
use App\Exports\Sheets\PpeMonthlyTableSheet;
use App\Models\PpeIssue;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The monthly PPE report as one Excel file: PPE given (per item and colour / size),
 * By reason, By project (when all projects are shown) and Deductions.
 *
 * @phpstan-import-type ItemRow from \App\Services\Ppe\PpeMonthly
 * @phpstan-import-type ReasonRow from \App\Services\Ppe\PpeMonthly
 * @phpstan-import-type ProjectRow from \App\Services\Ppe\PpeMonthly
 */
final readonly class PpeMonthlyExport implements Export, WithMultipleSheets
{
    /**
     * @param  list<ItemRow>  $items
     * @param  list<ReasonRow>  $reasons
     * @param  list<ProjectRow>|null  $projects  null when one project is shown
     * @param  Builder<PpeIssue>  $deductions  sorted (PpeMonthly::deductions)
     */
    public function __construct(
        private array $items,
        private array $reasons,
        private ?array $projects,
        private Builder $deductions,
    ) {}

    /** @return list<object> */
    public function sheets(): array
    {
        $sheets = [
            new PpeMonthlyTableSheet(
                'PPE given',
                ['PPE Description', 'ERP code', 'Unit', 'Our employees', 'Subcontractors', 'Total'],
                [36, 16, 8, 15, 15, 10],
                array_map(static fn (array $r): array => [
                    $r['variant'] === null || $r['variant']->label() === 'Standard' ? $r['item']->name : $r['item']->name.' ('.$r['variant']->label().')',
                    $r['variant']?->erp_item_code,
                    $r['item']->unit,
                    $r['employees'],
                    $r['subcontractors'],
                    $r['total'],
                ], $this->items),
                ['Total', null, null, ...self::sums($this->items, ['employees', 'subcontractors', 'total'])],
            ),
            new PpeMonthlyTableSheet(
                'By reason',
                ['Reason', 'Times given', 'Pieces', 'Deductions (AED)'],
                [44, 13, 10, 17],
                array_map(static fn (array $r): array => [$r['reason']?->name ?? 'No reason', $r['issues'], $r['qty'], $r['deductions']], $this->reasons),
                ['Total', ...self::sums($this->reasons, ['issues', 'qty', 'deductions'])],
            ),
        ];

        if ($this->projects !== null) {
            $sheets[] = new PpeMonthlyTableSheet(
                'By project',
                ['Project No', 'Project Name', 'Times given', 'Pieces', 'Deductions (AED)'],
                [12, 30, 13, 10, 17],
                array_map(static fn (array $r): array => [$r['project']->code, $r['project']->name, $r['issues'], $r['qty'], $r['deductions']], $this->projects),
                ['Total', null, ...self::sums($this->projects, ['issues', 'qty', 'deductions'])],
            );
        }

        $sheets[] = new PpeDeductionsSheet($this->deductions);

        return $sheets;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $keys
     * @return list<int|float>
     */
    private static function sums(array $rows, array $keys): array
    {
        return array_map(static fn (string $key): int|float => array_sum(array_column($rows, $key)), $keys);
    }
}
