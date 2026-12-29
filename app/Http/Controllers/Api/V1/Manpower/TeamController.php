<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Enums\LabourCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\TeamRequest;
use App\Http\Resources\ProjectResource;
use App\Models\AttendanceWorkDay;
use App\Models\Employee;
use App\Models\ManpowerAllocation;
use App\Models\ProjectZone;
use App\Models\SupplierWorker;
use App\Models\User;
use App\Services\Manpower\ForemanTeam;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** "My team": the signed-in foreman's own people (manpower.team on the project). */
final class TeamController extends Controller
{
    public function __construct(private readonly ForemanTeam $team, private readonly ManpowerAccess $access) {}

    /** Projects where the user has a team, and the categories. */
    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'projects' => ProjectResource::collection($this->access->projects($user, ManpowerAccess::TEAM)->orderByDesc('is_head_office')->orderBy('code')->get()),
            'categories' => array_map(static fn (LabourCategory $c): array => ['id' => $c->value, 'name' => $c->label()], LabourCategory::cases()),
        ]]);
    }

    public function show(TeamRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = $request->project();
        $date = $request->day();

        $mine = $this->team->mine($user, $project, $date);
        $lastDays = $this->team->lastDays($user, $project, $date);
        $inTeam = $mine->mapWithKeys(static fn (ManpowerAllocation $a): array => ['#'.$a->punch_no => true])->all();
        $present = $this->team->present($project, $date);
        $punched = $present->mapWithKeys(static fn (AttendanceWorkDay $d): array => ['#'.$d->punch_no => $d->countedIn()->toIso8601String()])->all();
        $others = $present->reject(static fn (AttendanceWorkDay $d): bool => isset($inTeam['#'.$d->punch_no]));
        $taken = $this->team->allocated($project->company_id, $date, array_values($others->map(static fn (AttendanceWorkDay $d): string => $d->punch_no)->all()))
            ->mapWithKeys(static fn (ManpowerAllocation $a): array => ['#'.$a->punch_no => ['name' => $a->foreman->name, 'project' => $a->project->code]])->all();

        return response()->json(['data' => [
            'date' => $date,
            'can_change' => ForemanTeam::isOpen($date),
            'team' => $mine->map(fn (ManpowerAllocation $a): array => [
                ...$this->person($a->punch_no, $a->employee, $a->supplierWorker),
                'in_at' => $punched['#'.$a->punch_no] ?? null, // null = chosen, but no punch here
                'zone' => $a->zone === null ? null : ['id' => $a->zone->public_id, 'name' => $a->zone->name],
                'category' => $a->category->value,
                'until' => $lastDays['#'.$a->punch_no] ?? $date,
            ])->values(),
            'others' => $others->map(fn (AttendanceWorkDay $d): array => [
                ...$this->person($d->punch_no, $d->employee, $d->supplierWorker),
                'in_at' => $d->countedIn()->toIso8601String(),
                'foreman' => $taken['#'.$d->punch_no] ?? null, // null = free
            ])->values(),
            'unknown' => $this->team->unknown($project, $date),
            'zones' => ProjectZone::query()->where('project_id', $project->id)->where('is_active', true)->orderBy('name')->get()
                ->map(static fn (ProjectZone $z): array => ['id' => $z->public_id, 'name' => $z->name]),
        ]]);
    }

    public function store(TeamRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = $this->team->choose($user, $request->project(), $request->day(), (string) $request->validated('until'),
            $request->people(), $request->zoneId(), (string) $request->validated('category'));
        if ($result === null) {
            throw ValidationException::withMessages(['people' => 'The list has changed since you opened it. Open the page again and choose once more.']);
        }

        return response()->json(['data' => $result]);
    }

    public function destroy(TeamRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->team->release($user, $request->project(), $request->day(), $request->people(), $request->boolean('later_too'));

        return response()->json(['data' => ['removed' => count($request->people())]]);
    }

    /** @return array{punch_no: string, name: string, trade: string|null, supplier: string|null} */
    private function person(string $punchNo, ?Employee $employee, ?SupplierWorker $worker): array
    {
        return [
            'punch_no' => $punchNo,
            'name' => $employee->full_name ?? $worker->name ?? $punchNo,
            'trade' => $employee !== null ? $employee->position?->title : $worker?->trade,
            'supplier' => $worker?->supplier->name,
        ];
    }
}
