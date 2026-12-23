<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AttendanceSync;
use App\Models\User;
use App\Services\Attendance\AttendanceSyncRunner;
use App\Support\Audit\ActingUser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** An update started with "Update now". */
final class SyncAttendance implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly int $syncId, public readonly int $userId) {}

    public function handle(AttendanceSyncRunner $runner): void
    {
        $sync = AttendanceSync::query()->find($this->syncId);
        if ($sync === null || ! $sync->status->isOpen()) {
            return;
        }

        ActingUser::run(User::query()->find($this->userId), fn (): AttendanceSync => $runner->execute($sync));
    }
}
