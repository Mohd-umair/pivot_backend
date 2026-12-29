<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\SiteTransferStatus;
use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;
use App\Models\Project;
use App\Models\SiteTransferRequest;
use App\Models\User;
use App\Services\Employees\EmployeeTransferService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The requests a user may decide, and OK / Reject. A user decides for the
 * projects where they hold attendance.transfer-requests.approve: the worker's NEW site. They do
 * not need any right on the project the worker leaves.
 */
final readonly class SiteTransferService
{
    public function __construct(
        private EmployeeTransferService $transfers,
        private PermissionResolver $permissions,
    ) {}

    /** @return Builder<SiteTransferRequest> the requests for the projects where the user holds the permission */
    public function on(User $user, string $permission): Builder
    {
        $ids = $this->permissions->for($user)->projectIdsWith($permission);

        return SiteTransferRequest::query()->where('company_id', $user->company_id)
            ->when($ids !== null, static fn (Builder $q) => $q->whereHas('projects', static fn (Builder $p) => $p->whereIn('projects.id', $ids ?? [])));
    }

    /** @return list<int>|null the projects a user may approve for; null = every project */
    public function projectIds(User $user): ?array
    {
        return $this->permissions->for($user)->projectIdsWith(SiteTransferNotifier::PERMISSION);
    }

    /** @param Project|null $to needed only when the site is shared by several projects */
    public function approve(SiteTransferRequest $request, User $user, ?Project $to): SiteTransferRequest
    {
        return DB::transaction(function () use ($request, $user, $to): SiteTransferRequest {
            $request = $this->lockPending($request);
            $to = $this->target($request, $user, $to);

            /** @var Employee|null $employee */
            $employee = Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->whereKey($request->employee_id)->lockForUpdate()->first();
            if ($employee === null) {
                throw new DomainRuleViolation('This employee was deleted.');
            }

            // What the ERP still says: carried over when an earlier OK is still waiting for it.
            $waiting = SiteTransferRequest::query()->where('employee_id', $employee->id)->where('erp_waiting', true)->latest('id')->first();
            $erpProject = $waiting !== null ? $waiting->erp_project_id : $employee->current_project_id;
            SiteTransferRequest::query()->where('employee_id', $employee->id)->where('erp_waiting', true)->update(['erp_waiting' => false]);

            $today = CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
            $request->fill([
                'status' => SiteTransferStatus::Approved,
                'from_project_id' => $employee->current_project_id,
                'to_project_id' => $to->id,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'erp_waiting' => $erpProject !== $to->id,
                'erp_project_id' => $erpProject,
            ])->save();
            $this->transfers->transfer($employee, $to, $today, "Punches at {$to->code} since {$request->since->toDateString()}");

            return $request;
        });
    }

    public function reject(SiteTransferRequest $request, User $user, ?string $note): SiteTransferRequest
    {
        return DB::transaction(function () use ($request, $user, $note): SiteTransferRequest {
            $request = $this->lockPending($request);
            $request->fill([
                'status' => SiteTransferStatus::Rejected,
                'decided_by' => $user->id,
                'decided_at' => now(),
                'note' => $note,
            ])->save();

            return $request;
        });
    }

    /** Two managers can press at the same time: only the first one counts. */
    private function lockPending(SiteTransferRequest $request): SiteTransferRequest
    {
        /** @var SiteTransferRequest $fresh */
        $fresh = SiteTransferRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
        if ($fresh->status !== SiteTransferStatus::Pending) {
            throw new DomainRuleViolation('This request is already closed. Refresh the page to see the latest list.');
        }

        return $fresh;
    }

    private function target(SiteTransferRequest $request, User $user, ?Project $to): Project
    {
        $allowed = $this->projectIds($user);
        $choices = $request->projects->filter(static fn (Project $p): bool => $allowed === null || in_array($p->id, $allowed, true));

        if ($to === null) {
            // A shared gate: even when the user may approve only one of its projects, they say which.
            if ($request->projects->count() !== 1 || $choices->isEmpty()) {
                throw new DomainRuleViolation('Several projects use this device. Choose the project first.');
            }

            return $choices->firstOrFail();
        }

        return $choices->firstWhere('id', $to->id)
            ?? throw new DomainRuleViolation("You cannot transfer this worker to {$to->code} from here.");
    }
}
