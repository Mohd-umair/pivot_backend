<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Support\ComplianceColumns;
use App\Exports\Support\SheetLayout;
use App\Models\Project;
use App\Services\Compliance\ComplianceWindow;
use App\Support\Auth\ComplianceVisibility;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * One row per project with the compliance counts, and a total row.
 *
 * @phpstan-import-type ProjectCounts from \App\Services\Compliance\ComplianceService
 */
final readonly class ComplianceSummarySheet implements FromArray, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    private const array COUNT_KEYS = ['total', 'valid', 'due_soon', 'overdue', 'missing', 'certificates_due_soon', 'certificates_overdue', 'ids_due_soon', 'ids_overdue'];

    private ComplianceColumns $columns;

    private ComplianceVisibility $visible;

    /** @param array<int, ProjectCounts> $counts keyed by project id (0 = no project) */
    public function __construct(private array $counts, private ComplianceWindow $window, ComplianceVisibility $visible)
    {
        $this->columns = new ComplianceColumns($visible, inductions: [3, 4, 5, 6], certificates: [7, 8], documents: [9, 10]);
        $this->visible = $visible;
    }

    /** @return list<list<int|string|null>> */
    public function array(): array
    {
        /** @var array<int, string> $codes */
        $codes = Project::query()->whereIn('id', array_keys($this->counts))->pluck('code', 'id')->all();
        /** @var array<int, string> $names */
        $names = Project::query()->whereIn('id', array_keys($this->counts))->pluck('name', 'id')->all();

        $rows = [];
        $totals = array_fill_keys(self::COUNT_KEYS, 0);
        foreach ($this->counts as $projectId => $c) {
            $values = [
                'total' => $c['total'],
                ...$c['induction'],
                'certificates_due_soon' => $c['certificates_due_soon'],
                'certificates_overdue' => $c['certificates_overdue'],
                'ids_due_soon' => $c['ids_due_soon'],
                'ids_overdue' => $c['ids_overdue'],
            ];
            foreach (self::COUNT_KEYS as $key) {
                $totals[$key] += $this->isShown($key, $projectId) ? $values[$key] : 0;
            }
            $rows[] = $this->columns->row(
                [$codes[$projectId] ?? '-', $names[$projectId] ?? 'No project', ...array_map(fn (string $k): int => $values[$k], self::COUNT_KEYS)],
                $projectId === 0 ? null : $projectId,
            );
        }

        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a[0], (string) $b[0]));
        $rows[] = $this->columns->only(['Total', '', ...array_values($totals)]);

        return $rows;
    }

    /** The total adds up only the numbers shown above it. */
    private function isShown(string $key, int $projectId): bool
    {
        $projects = match (true) {
            $key === 'total' => null,
            str_starts_with($key, 'certificates_') => $this->visible->certificates,
            str_starts_with($key, 'ids_') => $this->visible->documents,
            default => $this->visible->inductions,
        };

        return ComplianceVisibility::covers($projects, $projectId === 0 ? null : $projectId);
    }

    /** @return list<string> */
    public function headings(): array
    {
        $days = $this->window->dueSoonDays();

        return $this->columns->only([
            'Project code', 'Project name', 'Active employees',
            'Induction valid', "Induction due soon ({$days} days)", 'Induction overdue', 'Induction missing',
            'Certificates due soon', 'Certificates expired', 'IDs due soon', 'IDs expired',
        ]);
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths($this->columns->only([14, 32, 17, 15, 24, 17, 17, 20, 20, 14, 12]));
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'Summary';
    }
}
