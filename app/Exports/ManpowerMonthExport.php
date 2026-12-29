<?php

declare(strict_types=1);

namespace App\Exports;

use App\Enums\DifferenceKind;
use App\Exports\Sheets\ManpowerSheet;
use App\Models\ManpowerMonth;
use App\Models\Project;
use App\Services\Manpower\ManpowerReport;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The final manpower report of a confirmed month: man-days per day, the
 * suppliers against their timesheets, the hours of every worker, and the
 * differences someone settled.
 *
 * @phpstan-import-type Record from \App\Services\Manpower\MonthRecord
 * @phpstan-import-type Person from \App\Services\Manpower\MonthRecord
 * @phpstan-import-type Sum from ManpowerReport
 */
final readonly class ManpowerMonthExport implements Export, WithMultipleSheets
{
    private CarbonImmutable $first;

    /** @var Record */
    private array $record;

    public function __construct(private Project $project, private ManpowerMonth $month)
    {
        $this->first = CarbonImmutable::parse("{$month->month}-01");
        /** @var Record $record */
        $record = $month->record;
        $this->record = $record;
    }

    /** @return list<ManpowerSheet> */
    public function sheets(): array
    {
        return [$this->summary(), $this->suppliers(), $this->labour('Pivot labour', false), $this->labour('Supplier labour', true), $this->differences()];
    }

    private function summary(): ManpowerSheet
    {
        $own = $this->record['own'];
        $supplier = $this->record['supplier'];

        return new ManpowerSheet(
            'Month', [...$this->lines('Monthly Manpower Report'), 'Hrs = the hours of all the people in the column together. No break is taken off.', ...$this->open()],
            [['Date', 'Pivot', null, 'Suppliers', null, 'Total', null], [null, ...array_merge(...array_fill(0, 3, ['Nos.', 'Hrs']))]],
            [18, ...array_fill(0, 6, 11)],
            array_map(static fn (array $d): array => [
                CarbonImmutable::parse($d['date'])->format('d-M-Y'), ...self::pair($d['own']), ...self::pair($d['supplier']), ...self::pair(ManpowerReport::total([$d['own'], $d['supplier']])),
            ], $this->record['days']),
            [['Total man-days', ...self::pair($own), ...self::pair($supplier), ...self::pair(ManpowerReport::total([$own, $supplier]))]],
            2,
        );
    }

    private function suppliers(): ManpowerSheet
    {
        return new ManpowerSheet(
            'Suppliers', $this->lines('Monthly Manpower Report: Suppliers'),
            [['Supplier', 'Workers', 'Timesheet man-days', 'Timesheet hrs', 'Our man-days', 'Our hrs', 'Settled workers', 'Timesheet file']],
            [30, 10, 13, 13, 13, 13, 12, 34],
            array_map(static fn (array $s): array => [
                $s['supplier'], $s['workers'],
                $s['timesheet'] === null ? null : $s['theirs']['days'], $s['timesheet'] === null ? null : self::hours($s['theirs']['minutes']),
                $s['ours']['days'], self::hours($s['ours']['minutes']), $s['settled'], $s['timesheet']['file'] ?? 'No timesheet',
            ], $this->record['suppliers']),
        );
    }

    private function labour(string $title, bool $supplier): ManpowerSheet
    {
        $people = array_values(array_filter($this->record['people'], static fn (array $p): bool => ($p['supplier'] !== null) === $supplier));
        $days = range(1, $this->first->daysInMonth);

        return new ManpowerSheet(
            $title, [...$this->lines("Monthly Manpower Report: {$title}"), 'Hours of each day. P = was here, but the out punch is missing.'],
            [['S.No', 'Punch number', 'Name', ...($supplier ? ['Supplier'] : []), 'Position / trade', ...array_map(strval(...), $days), 'Days', 'Hrs']],
            [6, 14, 28, ...($supplier ? [22] : []), 22, ...array_fill(0, count($days), 5), 7, 9],
            array_map(static fn (array $p, int $i): array => [
                $i + 1, $p['punch_no'], $p['name'], ...($supplier ? [$p['supplier']] : []), $p['trade'],
                ...array_map(static fn (int $d): float|string|null => ! array_key_exists($d, $p['days']) ? null : ($p['days'][$d] === null ? 'P' : self::hours($p['days'][$d])), $days),
                count($p['days']), self::hours((int) array_sum($p['days'])),
            ], $people, array_keys($people)),
        );
    }

    private function differences(): ManpowerSheet
    {
        $rows = [];
        foreach ($this->record['suppliers'] as $s) {
            foreach ($s['people'] as $p) {
                foreach ($p['differences'] as $d) {
                    $rows[] = [
                        $s['supplier'], $p['punch_no'], $p['name'], $this->first->addDays($d['day'] - 1)->format('d-M-Y'), DifferenceKind::from($d['kind'])->label(),
                        $d['theirs'] === null ? null : self::hours($d['theirs']), $d['ours'] === null ? null : self::hours($d['ours']),
                        $p['settled']['reason'] ?? null, $p['settled']['by'] ?? null,
                    ];
                }
            }
        }

        return new ManpowerSheet(
            'Differences', $this->lines('Monthly Manpower Report: Differences with the suppliers\' timesheets'),
            [['Supplier', 'Punch number', 'Name', 'Date', 'Difference', 'Timesheet hrs', 'Our hrs', 'Reason', 'Settled by']],
            [26, 14, 28, 13, 26, 11, 9, 40, 22], $rows,
        );
    }

    /** @return list<string> */
    private function lines(string $title): array
    {
        $at = $this->month->created_at->copy()->setTimezone((string) config('induction.timezone'))->format('d-M-Y H:i');

        return [
            $title, "Project: {$this->project->code} {$this->project->name}", 'Month: '.$this->first->format('F Y'),
            "Confirmed by {$this->month->author?->name} on {$at}",
        ];
    }

    /** @return list<string> what was still open when the month was confirmed, and why that was fine */
    private function open(): array
    {
        $open = $this->record['open'];
        $list = array_filter([
            'teams not approved' => $open['teams_sent'] + $open['teams_returned'] + $open['teams_not_sent'],
            'man-days without hours (out punch missing)' => $open['no_hours'],
            'man-days in no team' => $open['no_team'],
            'suppliers without a timesheet' => count($open['no_timesheet']),
        ]);
        if ($list === []) {
            return [];
        }
        $text = implode(', ', array_map(static fn (string $what, int $n): string => "{$n} {$what}", array_keys($list), $list));

        return ["Open when confirmed: {$text}", 'Note: '.$this->month->note];
    }

    /**
     * @param  Sum  $sum
     * @return array{int, float}
     */
    private static function pair(array $sum): array
    {
        return [$sum['people'], self::hours($sum['minutes'])];
    }

    private static function hours(int $minutes): float
    {
        return round($minutes / 60, 1);
    }
}
