<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceSyncStatus;
use App\Exceptions\DomainRuleViolation;
use App\Jobs\SyncAttendance;
use App\Models\AttendanceSync;
use App\Models\Company;
use App\Models\User;
use App\Support\Audit\ActingUser;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Starts attendance updates and records how they ended. Only one at a time. */
final readonly class AttendanceSyncRunner
{
    public function __construct(
        private AttendanceSyncer $syncer,
        private SiteTransferRaiser $transfers,
        private ErpTimeFiller $erpTimes,
    ) {}

    /** "Update now" in the app: queued, so the page answers at once. */
    public function queue(User $user): AttendanceSync
    {
        $sync = ActingUser::run($user, fn (): AttendanceSync => $this->open());
        SyncAttendance::dispatch($sync->id, $user->id);

        return $sync;
    }

    /** Console and schedule. */
    public function runNow(): AttendanceSync
    {
        return $this->execute($this->open());
    }

    public function execute(AttendanceSync $sync): AttendanceSync
    {
        $sync->forceFill(['status' => AttendanceSyncStatus::Running, 'started_at' => now()])->save();

        try {
            $sync->forceFill([
                'counts' => $this->syncer->sync($sync->company_id),
                'status' => AttendanceSyncStatus::Completed,
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            // The full text (with SQL and server names) is for the log only.
            Log::error('Attendance update failed', ['sync' => $sync->public_id, 'error' => $e->getMessage()]);
            $sync->forceFill([
                'status' => AttendanceSyncStatus::Failed,
                'message' => 'The attendance database could not be read. Ask IT to run "php artisan biotime:check" on the server. The numbers from the last good update are kept.',
                'finished_at' => now(),
            ])->save();

            return $sync;
        }

        $this->fillFromErp($sync);

        if (! config('attendance.transfer_requests')) {
            return $sync;
        }

        try {
            $sync->forceFill(['counts' => [...($sync->counts ?? []), 'new_transfer_requests' => $this->transfers->refresh($sync->company_id)]])->save();
        } catch (Throwable $e) {
            // The punches are in; the next update tries the requests again.
            Log::error('Transfer requests could not be updated', ['sync' => $sync->public_id, 'error' => $e->getMessage()]);
        }

        return $sync;
    }

    /** The punches are in either way; a day the ERP could not be read is tried again on the next update. */
    private function fillFromErp(AttendanceSync $sync): void
    {
        if (! config('attendance.erp_times')) {
            return;
        }

        try {
            $counts = ['filled_from_erp' => $this->erpTimes->fill($sync->company_id, CarbonImmutable::parse(BusinessDate::today()))];
        } catch (Throwable $e) {
            Log::error('Missing times could not be read from the ERP', ['sync' => $sync->public_id, 'error' => $e->getMessage()]);
            $counts = ['erp_failed' => 1];
        }
        $sync->forceFill(['counts' => [...($sync->counts ?? []), ...$counts]])->save();
    }

    public function companyId(): int
    {
        $id = Company::query()->where('code', (string) config('attendance.company_code'))->value('id');
        if ($id === null) {
            throw new DomainRuleViolation('No company with code "'.config('attendance.company_code').'" (ATTENDANCE_COMPANY_CODE).');
        }

        return (int) $id;
    }

    /** @return array{running: bool, failed_message: string|null, last_success_at: string|null, erp_failed: bool, unknown_people: int, scheduled: bool, every_minutes: int} */
    public function status(int $companyId): array
    {
        $latest = AttendanceSync::query()->where('company_id', $companyId)->latest('id')->first();
        $good = AttendanceSync::query()->where('company_id', $companyId)->where('status', AttendanceSyncStatus::Completed)->latest('id')->first();

        return [
            'running' => $latest !== null && $latest->status->isOpen() && ! $this->isStale($latest),
            'failed_message' => $latest?->status === AttendanceSyncStatus::Failed ? $latest->message : null,
            'last_success_at' => $good?->finished_at?->toIso8601String(),
            'erp_failed' => isset($good->counts['erp_failed']),
            'unknown_people' => (int) ($good->counts['unknown_people'] ?? 0),
            'scheduled' => (bool) config('attendance.enabled'),
            'every_minutes' => (int) config('attendance.every_minutes'),
        ];
    }

    private function open(): AttendanceSync
    {
        $companyId = $this->companyId();

        // The lock makes "is one running?" and "start one" a single step.
        return Cache::lock("attendance-sync:open:{$companyId}", 10)->block(5, function () use ($companyId): AttendanceSync {
            $open = AttendanceSync::query()->where('company_id', $companyId)
                ->whereIn('status', [AttendanceSyncStatus::Queued, AttendanceSyncStatus::Running])->get();
            foreach ($open as $sync) {
                if (! $this->isStale($sync)) {
                    throw new DomainRuleViolation('An attendance update is already running. Wait for it to finish.');
                }
                $sync->forceFill([
                    'status' => AttendanceSyncStatus::Failed,
                    'message' => 'The update did not finish (the server or worker stopped).',
                    'finished_at' => now(),
                ])->save();
            }

            return AttendanceSync::query()->create(['company_id' => $companyId]);
        });
    }

    /** Left open by a crashed worker; it must not block every next one. */
    private function isStale(AttendanceSync $sync): bool
    {
        return $sync->updated_at !== null
            && $sync->updated_at->lt(now()->subMinutes((int) config('attendance.stale_after_minutes')));
    }
}
