<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Settings\SettingsRepository;
use App\Enums\SiteTransferStatus;
use App\Models\Employee;
use App\Models\SiteTransferRequest;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * After every attendance update: raises a request for each worker who punched
 * at another site for enough days in a row, keeps the open ones up to date,
 * and closes those that no longer apply. It never transfers anyone.
 *
 * A rejected request is not raised again while the worker stays at that site.
 * It can come back once they have punched somewhere else in between.
 *
 * @phpstan-import-type Row from OtherSiteReport
 */
final readonly class SiteTransferRaiser
{
    public function __construct(
        private OtherSiteReport $report,
        private SettingsRepository $settings,
        private SiteTransferNotifier $notifier,
    ) {}

    /** Days in a row at another site before a request (Admin > Settings). */
    public function requestDays(): int
    {
        return max(1, $this->settings->integer('transfer_request_days', 2));
    }

    /** @return int new requests */
    public function refresh(int $companyId): int
    {
        $minDays = $this->requestDays();
        $away = $this->report->everyone($companyId)->keyBy(static fn (array $r): int => $r['employee']->id);
        $open = $this->latest($companyId, SiteTransferStatus::Pending);
        $rejected = $this->latest($companyId, SiteTransferStatus::Rejected);

        foreach ($open as $employeeId => $request) {
            $row = $away->get($employeeId);
            if ($row === null || ! $this->sameSite($request, $row)) {
                $this->close($request);
                $open->forget($employeeId);
            } else {
                $this->update($request, $row);
            }
        }

        $new = new EloquentCollection;
        foreach ($away as $employeeId => $row) {
            if ($open->has($employeeId)) {
                continue;
            }
            $no = $rejected->get($employeeId);
            if ($no !== null && $this->sameSite($no, $row) && $row['since'] <= $no->last_day->toDateString()) {
                // Still the stay that was rejected: remember how far it goes, as old punches are cleared.
                $this->update($no, $row);

                continue;
            }
            if ($row['days'] >= $minDays && ($request = $this->raise($companyId, $row)) !== null) {
                $new->push($request);
            }
        }

        $this->notifier->notify($companyId, $new);

        return $new->count();
    }

    /** @return Collection<int, SiteTransferRequest> latest one per employee id */
    private function latest(int $companyId, SiteTransferStatus $status): Collection
    {
        return SiteTransferRequest::query()->where('company_id', $companyId)->where('status', $status)
            ->with('projects')->orderBy('id')->get()
            ->toBase()->keyBy(static fn (SiteTransferRequest $r): int => $r->employee_id);
    }

    /** @param Row $row */
    private function sameSite(SiteTransferRequest $request, array $row): bool
    {
        return $request->projects->modelKeys() !== []
            && array_intersect($request->projects->modelKeys(), $row['device']->projects->modelKeys()) !== [];
    }

    /** @param Row $row */
    private function raise(int $companyId, array $row): ?SiteTransferRequest
    {
        return DB::transaction(function () use ($companyId, $row): ?SiteTransferRequest {
            // Someone may have pressed OK, or moved the worker, while the list was worked out.
            $now = Employee::query()->withoutGlobalScopes()->whereKey($row['employee']->id)->lockForUpdate()->first(['id', 'current_project_id']);
            if ($now === null || $now->current_project_id !== $row['employee']->current_project_id) {
                return null;
            }

            $request = SiteTransferRequest::query()->create([
                'company_id' => $companyId,
                'employee_id' => $now->id,
                'from_project_id' => $now->current_project_id,
                ...$this->seen($row),
            ]);
            $request->projects()->attach($row['device']->projects->modelKeys());

            return $request;
        });
    }

    /** @param Row $row */
    private function update(SiteTransferRequest $request, array $row): void
    {
        // Only while its status is unchanged: OK may be pressed at this very moment.
        $changed = SiteTransferRequest::query()->whereKey($request->id)->where('status', $request->status)->update([
            ...$this->seen($row),
            ...($request->status === SiteTransferStatus::Pending ? ['from_project_id' => $row['employee']->current_project_id] : []),
        ]);
        if ($changed > 0 && $request->status === SiteTransferStatus::Pending) {
            $request->projects()->sync($row['device']->projects->modelKeys());
        }
    }

    private function close(SiteTransferRequest $request): void
    {
        SiteTransferRequest::query()->whereKey($request->id)->where('status', SiteTransferStatus::Pending)
            ->update(['status' => SiteTransferStatus::Withdrawn, 'decided_at' => now()]);
    }

    /**
     * @param  Row  $row
     * @return array{device_name: string, days: int, since: string, last_day: string, last_punch_at: string}
     */
    private function seen(array $row): array
    {
        return [
            'device_name' => $row['device']->name ?? $row['device']->serial,
            'days' => $row['days'],
            'since' => $row['since'],
            'last_day' => $row['last_day'],
            'last_punch_at' => $row['last_punch_at'],
        ];
    }
}
