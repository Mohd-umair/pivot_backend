<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Models\Employee;
use App\Models\SupplierWorker;

/** Who a punch number is, as every manpower page shows it. */
final class WorkerInfo
{
    /** @return array{punch_no: string, name: string, trade: string|null, supplier: string|null} */
    public static function of(string $punchNo, ?Employee $employee, ?SupplierWorker $worker): array
    {
        return [
            'punch_no' => $punchNo,
            'name' => $employee->full_name ?? $worker->name ?? $punchNo,
            'trade' => $employee !== null ? $employee->position?->title : $worker?->trade,
            'supplier' => $worker?->supplier->name,
        ];
    }
}
