<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\TeamDay;
use App\Models\TeamDayStep;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\TeamApprovals;
use App\Services\Manpower\TeamDays;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The engineer's check of the days foremen sent (manpower.approvals on the project). */
final class TeamApprovalController extends Controller
{
    public function __construct(private readonly ManpowerAccess $access, private readonly TeamApprovals $approvals, private readonly TeamDays $days) {}

    public function options(Request $request): JsonResponse
    {
        return response()->json(['data' => ['projects' => ProjectResource::collection(
            $this->access->projects($this->me($request), 'manpower.approvals.view')->orderByDesc('is_head_office')->orderBy('code')->get()
        )]]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.BusinessDate::today()],
            'project' => ['nullable', 'string'],
        ]);
        $projects = $this->access->projects($this->me($request), 'manpower.approvals.view')
            ->when($request->filled('project'), static fn ($q) => $q->where('public_id', $request->string('project')->toString()))->pluck('id')->all();
        $ids = array_values(array_map(intval(...), $projects));

        return response()->json(['data' => [
            'teams' => $this->approvals->teams($ids, $request->string('date')->toString()),
            'waiting' => $this->approvals->waiting($ids),
        ]]);
    }

    public function show(Request $request, TeamDay $teamDay): JsonResponse
    {
        $this->mayCheck($request, $teamDay, 'manpower.approvals.view');
        $teamDay->load(['project', 'foreman', 'reviewer', 'steps.user']);

        return response()->json(['data' => [
            'id' => $teamDay->public_id,
            'project' => new ProjectResource($teamDay->project),
            'foreman' => $teamDay->foreman->name,
            'date' => $teamDay->work_date->toDateString(),
            'status' => $teamDay->status->value,
            'own' => $teamDay->foreman_id === $this->me($request)->id, // nobody approves their own team
            'people' => $this->approvals->people($teamDay),
            'steps' => $teamDay->steps->map(static fn (TeamDayStep $s): array => [
                'step' => $s->step->value, 'by' => $s->user->name, 'at' => $s->created_at->toIso8601String(), 'people' => $s->people, 'note' => $s->note,
            ]),
        ]]);
    }

    public function decide(Request $request, TeamDay $teamDay): JsonResponse
    {
        $this->mayCheck($request, $teamDay, 'manpower.approvals.approve');
        $user = $this->me($request);
        abort_if($teamDay->foreman_id === $user->id, 403, 'You cannot approve your own team.');
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'return'])],
            'note' => ['nullable', 'required_if:decision,return', 'string', 'max:500'],
        ], ['note.required_if' => 'Write what must be changed.']);

        if (! $this->days->decide($teamDay, $user, $data['decision'] === 'approve', $data['decision'] === 'approve' ? null : (string) $data['note'])) {
            throw ValidationException::withMessages(['decision' => 'This day has changed since you opened it. Open it again.']);
        }

        return $this->show($request, $teamDay->refresh());
    }

    private function mayCheck(Request $request, TeamDay $day, string $permission): void
    {
        abort_unless($this->access->projects($this->me($request), $permission)->whereKey($day->project_id)->exists(), 403);
    }

    private function me(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
