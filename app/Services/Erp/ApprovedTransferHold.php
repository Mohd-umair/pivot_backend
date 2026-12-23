<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Models\Employee;
use App\Models\SiteTransferRequest;

/**
 * Keeps a transfer that was approved in the app until the ERP catches up.
 * While the ERP still names the project it named before the OK, the worker
 * stays on the new one. As soon as the ERP's value changes, the ERP wins again.
 */
final class ApprovedTransferHold
{
    /** @var array<int, SiteTransferRequest> by employee id */
    private array $waiting = [];

    public function load(int $companyId): void
    {
        $this->waiting = SiteTransferRequest::query()->where('company_id', $companyId)->where('erp_waiting', true)
            ->orderBy('id')->get()->keyBy('employee_id')->all();
    }

    /** True: leave the worker where the app put them. */
    public function keeps(Employee $employee, int $erpProjectId): bool
    {
        $request = $this->waiting[$employee->id] ?? null;
        if ($request === null) {
            return false;
        }
        if ($erpProjectId === $request->erp_project_id && $employee->current_project_id === $request->to_project_id) {
            return true;
        }

        $request->forceFill(['erp_waiting' => false])->save();
        unset($this->waiting[$employee->id]);

        return false;
    }
}
