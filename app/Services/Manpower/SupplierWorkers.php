<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Models\LabourSupplier;
use App\Models\SupplierWorker;
use Illuminate\Support\Facades\DB;

/**
 * Adds, changes and removes supplier workers, and points the attendance rows
 * of their punch number to them, so days before the worker was added get the
 * name too.
 *
 * @phpstan-type WorkerData array{punch_no: string, name: string, supplier: string, trade: string|null, project_id: int, is_active: bool}
 */
final readonly class SupplierWorkers
{
    /** @param WorkerData $data */
    public function save(int $companyId, array $data, ?SupplierWorker $worker = null): SupplierWorker
    {
        return DB::transaction(function () use ($companyId, $data, $worker): SupplierWorker {
            $worker ??= new SupplierWorker(['company_id' => $companyId]);
            $worker->fill([
                'labour_supplier_id' => LabourSupplier::named($companyId, $data['supplier'])->id,
                'project_id' => $data['project_id'],
                'punch_no' => $data['punch_no'],
                'name' => $data['name'],
                'trade' => $data['trade'],
                'is_active' => $data['is_active'],
            ]);
            $numberChanged = $worker->isDirty('punch_no');
            $worker->save();

            if ($numberChanged) {
                $this->unlink($worker);
                $this->link($worker);
            }

            return $worker;
        });
    }

    public function delete(SupplierWorker $worker): void
    {
        DB::transaction(function () use ($worker): void {
            $this->unlink($worker);
            $worker->delete();
        });
    }

    private function link(SupplierWorker $worker): void
    {
        $days = DB::table('attendance_work_days')->where('company_id', $worker->company_id)
            ->where('punch_no', $worker->punch_no)->whereNull('employee_id');

        (clone $days)->whereNull('project_id')->update(['project_id' => $worker->project_id]);
        $days->update(['supplier_worker_id' => $worker->id, 'updated_at' => now()]);
    }

    private function unlink(SupplierWorker $worker): void
    {
        DB::table('attendance_work_days')->where('supplier_worker_id', $worker->id)
            ->update(['supplier_worker_id' => null, 'updated_at' => now()]);
    }
}
