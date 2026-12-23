<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\UpdateAttendanceDeviceRequest;
use App\Http\Resources\Attendance\AttendanceDeviceResource;
use App\Http\Resources\ProjectResource;
use App\Models\AttendanceDevice;
use App\Models\Project;
use App\Models\User;
use App\Services\Attendance\AttendanceDeviceService;
use App\Services\Attendance\AttendanceSyncRunner;
use App\Services\Attendance\DeviceProjectSuggester;
use App\Services\Attendance\MovedDeviceFinder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Admin > Punch devices (route group: can:attendance.devices, company-wide only). */
final class AttendanceDeviceController extends Controller
{
    public function __construct(
        private readonly AttendanceDeviceService $devices,
        private readonly AttendanceSyncRunner $runner,
        private readonly MovedDeviceFinder $moved,
    ) {}

    /** Every device (there are under a hundred), the projects to choose from, and the last update. */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $companyId = (int) $user->company_id;
        $projects = $this->devices->projects($companyId);
        $publicIds = $projects->pluck('public_id', 'id');
        $suggester = new DeviceProjectSuggester($projects);
        $devices = $this->devices->all($companyId);
        $moved = $this->moved->find($devices, $projects);

        return new JsonResponse([
            'data' => $devices->map(static fn (AttendanceDevice $d): array => [
                ...(new AttendanceDeviceResource($d))->resolve($request),
                'suggested' => array_map(static fn (int $id): string => (string) $publicIds[$id], $suggester->suggest($d->name)),
                // Most workers there belong to other projects: the device may have been moved.
                'maybe_moved' => ($hint = $moved[$d->id] ?? null) === null ? null : [
                    ...$hint,
                    'projects' => array_map(static fn (Project $p): array => (new ProjectResource($p))->resolve($request), $hint['projects']),
                ],
            ])->all(),
            'projects' => $projects->map(static fn (Project $p): array => (new ProjectResource($p))->resolve($request))->all(),
            'sync' => $this->runner->status($companyId),
        ]);
    }

    public function update(UpdateAttendanceDeviceRequest $request, AttendanceDevice $attendanceDevice): AttendanceDeviceResource
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($attendanceDevice->company_id === $user->company_id, 404);

        return new AttendanceDeviceResource(
            $this->devices->update($attendanceDevice, $request->projectIds(), $request->boolean('counted'))
        );
    }

    /** "Use suggestions": every counted device without a project gets the one in its name. */
    public function suggestions(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return new JsonResponse(['data' => ['set' => $this->devices->applySuggestions((int) $user->company_id)]]);
    }

    /** "Update now": queued, answers at once; the page asks again until it is done. */
    public function sync(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->runner->queue($user);

        return new JsonResponse(['data' => $this->runner->status((int) $user->company_id)], 202);
    }
}
