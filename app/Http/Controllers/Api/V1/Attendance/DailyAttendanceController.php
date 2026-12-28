<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DailyAttendanceRequest;
use App\Http\Resources\Attendance\WorkDayResource;
use App\Models\User;
use App\Services\Attendance\AttendanceSyncRunner;
use App\Services\Attendance\DailyAttendance;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Who worked on a day: in, out and hours from the punches (view only). */
final class DailyAttendanceController extends Controller
{
    public function __invoke(DailyAttendanceRequest $request, DailyAttendance $attendance, AttendanceSyncRunner $runner): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $companyId = (int) $user->company_id;

        return WorkDayResource::collection($attendance->page($user, $filters, $request->perPage()))->additional([
            'date' => $filters['date'],
            'totals' => $attendance->totals($user, $filters),
            'first_day' => $attendance->firstDay($companyId),
            'sync' => $runner->status($companyId),
        ]);
    }
}
