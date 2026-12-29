<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\IncidentListRequest;
use App\Http\Requests\Hse\IncidentRequest;
use App\Http\Resources\Hse\IncidentResource;
use App\Models\Employee;
use App\Models\Incident;
use App\Models\Project;
use App\Models\User;
use App\Services\Hse\IncidentService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Incidents on the user's projects, newest first, each with the workers involved. */
final class IncidentController extends Controller
{
    private const array WITH = [
        'project:id,public_id,code,name',
        'incidentType',
        'involvements.employee:id,public_id,employee_no,full_name,current_project_id',
        'involvements.injuryType',
    ];

    public function __construct(
        private readonly IncidentService $incidents,
        private readonly PermissionResolver $permissions,
    ) {}

    public function index(IncidentListRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $zone = (string) config('induction.timezone');
        $from = $request->validated('from');
        $to = $request->validated('to');
        $like = $request->likePattern();
        $type = $request->validated('type');

        $query = Incident::query()
            ->whereIn('project_id', Project::query()
                ->accessible($this->permissions->for($user)->projectIdsWith('safety.incidents.view'))
                ->select('id'))
            ->when($request->project(), fn (Builder $q, Project $p) => $q->where('project_id', $p->id))
            ->when(is_string($type), fn (Builder $q) => $q->whereHas('incidentType', fn (Builder $t) => $t->where('public_id', $type)))
            // Dates are Dubai calendar days; occurred_at is stored in UTC.
            ->when(is_string($from), fn (Builder $q) => $q->where('occurred_at', '>=', CarbonImmutable::parse((string) $from, $zone)->utc()))
            ->when(is_string($to), fn (Builder $q) => $q->where('occurred_at', '<', CarbonImmutable::parse((string) $to, $zone)->addDay()->utc()))
            ->when($like !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('report_no', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhereHas('involvements.employee', fn (Builder $e) => $e
                    ->where('full_name', 'like', $like)
                    ->orWhere('employee_no', 'like', $like))))
            ->with(self::WITH)
            ->orderByDesc('occurred_at')->orderByDesc('id');

        return IncidentResource::collection($query->paginate($request->perPage())->withQueryString());
    }

    /** Incidents a worker was involved in (profile tab). */
    public function forEmployee(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('safety.incidents.view', $employee);

        return IncidentResource::collection(
            Incident::query()
                ->whereHas('involvements', fn (Builder $q) => $q->where('employee_id', $employee->id))
                ->with(self::WITH)
                ->orderByDesc('occurred_at')->get()
        );
    }

    public function show(Incident $incident): IncidentResource
    {
        Gate::authorize('safety.incidents.view', $incident);

        return new IncidentResource($incident->load(self::WITH));
    }

    public function store(IncidentRequest $request): JsonResponse
    {
        /** @var Project $project */
        $project = $request->project();
        /** @var array{incident_type_id: int, occurred_at: string, report_no?: string|null, description?: string|null} $data */
        $data = $request->payload();
        $incident = $this->incidents->create($project, $data, $request->involved() ?? []);

        return (new IncidentResource($incident->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function update(IncidentRequest $request, Incident $incident): IncidentResource
    {
        $incident = $this->incidents->update($incident, $request->payload(), $request->involved());

        return new IncidentResource($incident->load(self::WITH));
    }

    public function destroy(Incident $incident): Response
    {
        Gate::authorize('safety.incidents.delete', $incident);
        $this->incidents->delete($incident);

        return response()->noContent();
    }
}
