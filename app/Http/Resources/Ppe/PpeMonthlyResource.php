<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\HseRefs;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The monthly PPE report: totals, pieces per item and colour / size, per reason and per project.
 *
 * @phpstan-import-type ItemRow from \App\Services\Ppe\PpeMonthly
 * @phpstan-import-type ReasonRow from \App\Services\Ppe\PpeMonthly
 * @phpstan-import-type ProjectRow from \App\Services\Ppe\PpeMonthly
 * @phpstan-import-type Totals from \App\Services\Ppe\PpeMonthly
 *
 * @property array{month: CarbonImmutable, totals: Totals, items: list<ItemRow>, reasons: list<ReasonRow>, projects: list<ProjectRow>} $resource
 */
final class PpeMonthlyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $month = $this->resource['month'];

        return [
            'month' => $month->format('Y-m'),
            'from' => $month->toDateString(),
            'to' => $month->endOfMonth()->toDateString(),
            'totals' => $this->resource['totals'],
            'items' => array_map(static fn (array $row): array => [
                'item' => HseRefs::lookup($row['item']),
                'variant' => $row['variant']?->label(),
                'erp_item_code' => $row['variant']?->erp_item_code,
                'employees' => $row['employees'],
                'subcontractors' => $row['subcontractors'],
                'total' => $row['total'],
            ], $this->resource['items']),
            'reasons' => array_map(static fn (array $row): array => [
                'reason' => HseRefs::lookup($row['reason']),
                'issues' => $row['issues'],
                'qty' => $row['qty'],
                'deductions' => $row['deductions'],
            ], $this->resource['reasons']),
            'projects' => array_map(static fn (array $row): array => [
                'project' => HseRefs::project($row['project']),
                'issues' => $row['issues'],
                'qty' => $row['qty'],
                'deductions' => $row['deductions'],
            ], $this->resource['projects']),
        ];
    }
}
