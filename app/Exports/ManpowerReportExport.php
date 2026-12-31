<?php

declare(strict_types=1);

namespace App\Exports;

use App\Enums\LabourTrade;
use App\Exports\Sheets\ManpowerSheet;
use App\Models\AbsentConfirmation;
use App\Models\Project;
use App\Services\Manpower\ManpowerReport;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * The Daily Manpower Report as Excel: the report with the trade columns of the
 * allocation form, the totals by category, the month so far, every person, and
 * the absent list.
 *
 * @phpstan-import-type Report from ManpowerReport
 * @phpstan-import-type Day from ManpowerReport
 * @phpstan-import-type Sum from ManpowerReport
 * @phpstan-import-type Absent from \App\Services\Manpower\AbsentList
 */
final readonly class ManpowerReportExport implements Export, WithMultipleSheets
{
    private const string OWN = 'Pivot';

    private const array STATUS = ['approved' => 'Approved', 'sent' => 'With the engineer', 'returned' => 'Sent back', 'not_sent' => 'Not sent'];

    /**
     * @param  Report  $report
     * @param  list<Day>  $month
     * @param  list<Absent>|null  $absent  null = the user may not see the absent list, so that sheet is left out
     */
    public function __construct(
        private Project $project,
        private string $date,
        private array $report,
        private array $month,
        private ?array $absent,
        private ?AbsentConfirmation $confirmed,
    ) {}

    /** @return list<ManpowerSheet> */
    public function sheets(): array
    {
        return [
            $this->allocation(), $this->categories(), ...($this->report['packages'] === [] ? [] : [$this->packages()]),
            $this->running(), $this->people(), ...($this->absent === null ? [] : [$this->absentList($this->absent)]),
        ];
    }

    private function allocation(): ManpowerSheet
    {
        $teams = $this->report['teams'];
        $trades = LabourTrade::cases();
        $rows = [];
        foreach ($this->report['rows'] as $i => $r) {
            $rows[] = [
                $i + 1, $r['supplier'] ?? self::OWN, $r['foreman'] ?? 'In no team', $r['status'] === null ? null : self::STATUS[$r['status']], $r['zone'], $r['category'],
                ...array_merge(...array_map(static fn (LabourTrade $t): array => self::pair($r['trades'][$t->value], true), $trades)), ...self::pair($r['total']),
            ];
        }
        $all = ManpowerReport::total([$this->report['own'], $this->report['supplier']]);
        $lines = [
            ...$this->lines('Daily Manpower Report'),
            "Teams: {$teams['approved']} approved, {$teams['sent']} with the engineer, {$teams['returned']} sent back, {$teams['not_sent']} not sent",
            'Hrs = the hours of all the people in the column together. No break is taken off.',
        ];
        if ($this->report['no_hours'] > 0) {
            $lines[] = "{$this->report['no_hours']} people are counted without hours, because their out punch is missing.";
        }

        return new ManpowerSheet(
            'Daily manpower', $lines,
            [
                ['S.No', 'Labour', 'Foreman', 'Team', 'Work area', 'Category', ...array_merge(...array_map(static fn (LabourTrade $t): array => [$t->label(), null], $trades)), 'Total', null],
                [null, null, null, null, null, null, ...array_merge(...array_fill(0, count($trades) + 1, ['Nos.', 'Hrs']))],
            ],
            [6, 22, 22, 16, 18, 18, ...array_fill(0, 2 * count($trades) + 2, 8)],
            $rows,
            [[null, 'Total', null, null, null, null, ...array_merge(...array_map(fn (LabourTrade $t): array => self::pair($this->report['trades'][$t->value]), $trades)), ...self::pair($all)]],
            7,
        );
    }

    private function categories(): ManpowerSheet
    {
        $own = $this->report['own'];
        $supplier = $this->report['supplier'];

        return $this->ownAndSupplier('By category', 'Category', 26,
            array_map(static fn (array $c): array => [$c['category'] ?? 'Not given (in no team)', $c['own'], $c['supplier']], $this->report['categories']), $own, $supplier);
    }

    /** Only for a project whose work areas are part of packages. */
    private function packages(): ManpowerSheet
    {
        return $this->ownAndSupplier('By package', 'Package', 34,
            array_map(static fn (array $p): array => [$p['package'] ?? 'No package (or in no team)', $p['own'], $p['supplier']], $this->report['packages']),
            $this->report['own'], $this->report['supplier']);
    }

    private function running(): ManpowerSheet
    {
        return $this->ownAndSupplier('Month so far', 'Date', 16,
            array_map(static fn (array $d): array => [CarbonImmutable::parse($d['date'])->format('d-M-Y'), $d['own'], $d['supplier']], $this->month),
            ManpowerReport::total(array_column($this->month, 'own')), ManpowerReport::total(array_column($this->month, 'supplier')), 'Total man-days');
    }

    /**
     * @param  list<array{string, Sum, Sum}>  $rows
     * @param  Sum  $own
     * @param  Sum  $supplier
     */
    private function ownAndSupplier(string $title, string $first, int $width, array $rows, array $own, array $supplier, string $total = 'Total'): ManpowerSheet
    {
        return new ManpowerSheet(
            $title, $this->lines("Daily Manpower Report: {$title}"),
            [[$first, self::OWN, null, 'Suppliers', null, 'Total', null], [null, ...array_merge(...array_fill(0, 3, ['Nos.', 'Hrs']))]],
            [$width, ...array_fill(0, 6, 11)],
            array_map(static fn (array $r): array => [$r[0], ...self::pair($r[1]), ...self::pair($r[2]), ...self::pair(ManpowerReport::total([$r[1], $r[2]]))], $rows),
            [[$total, ...self::pair($own), ...self::pair($supplier), ...self::pair(ManpowerReport::total([$own, $supplier]))]],
            2,
        );
    }

    private function people(): ManpowerSheet
    {
        return new ManpowerSheet(
            'People', $this->lines('Daily Manpower Report: People'),
            [['S.No', 'Punch number', 'Name', 'Labour', 'Position / trade', 'Trade column', 'Foreman', 'Work area', 'Category', 'In', 'Out', 'Hrs']],
            [6, 14, 30, 22, 24, 13, 22, 18, 18, 8, 8, 8],
            array_map(static fn (array $p, int $i): array => [
                $i + 1, $p['punch_no'], $p['name'], $p['supplier'] ?? self::OWN, $p['trade'], $p['group'], $p['foreman'] ?? 'In no team', $p['zone'], $p['category'],
                self::time($p['in_at']), self::time($p['out_at']), $p['minutes'] === null ? null : self::hours($p['minutes']),
            ], $this->report['people'], array_keys($this->report['people'])),
        );
    }

    /** @param list<Absent> $absent */
    private function absentList(array $absent): ManpowerSheet
    {
        $c = $this->confirmed;
        $at = $c?->created_at->copy()->setTimezone((string) config('induction.timezone'))->format('d-M-Y H:i');

        return new ManpowerSheet(
            'Absent',
            [
                ...$this->lines('Absent Report'),
                $c === null ? 'Not confirmed yet' : "Confirmed by {$c->author?->name} on {$at}, with ".count($c->people).' absent',
            ],
            [['S.No', 'Punch number', 'Name', 'Labour', 'Position / trade', 'Reason']],
            [6, 14, 32, 24, 26, 34],
            array_map(static fn (array $p, int $i): array => [$i + 1, $p['punch_no'], $p['name'], $p['supplier'] ?? self::OWN, $p['trade'], $p['reason']], $absent, array_keys($absent)),
        );
    }

    /** @return list<string> */
    private function lines(string $title): array
    {
        return [$title, "Project: {$this->project->code} {$this->project->name}", 'Date: '.CarbonImmutable::parse($this->date)->format('d-M-Y')];
    }

    /**
     * @param  Sum  $sum
     * @return array{int|null, float|null}
     */
    private static function pair(array $sum, bool $blank = false): array
    {
        return $blank && $sum['people'] === 0 ? [null, null] : [$sum['people'], self::hours($sum['minutes'])];
    }

    private static function hours(int $minutes): float
    {
        return round($minutes / 60, 1);
    }

    private static function time(?string $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse($at)->setTimezone((string) config('induction.timezone'))->format('H:i');
    }
}
