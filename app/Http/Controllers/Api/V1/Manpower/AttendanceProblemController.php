<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Enums\CorrectionKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\ProblemRequest;
use App\Http\Resources\ProjectResource;
use App\Models\AttendanceCorrection;
use App\Models\User;
use App\Services\Manpower\AttendanceProblems;
use App\Services\Manpower\ForemanTeam;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\WorkerInfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** The timekeeper's list: only the problems of a day, and how they were settled (manpower.correct on the project). */
final class AttendanceProblemController extends Controller
{
    public function __construct(private readonly AttendanceProblems $problems, private readonly ManpowerAccess $access) {}

    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => ['projects' => ProjectResource::collection(
            $this->access->projects($user, ManpowerAccess::CORRECT)->orderByDesc('is_head_office')->orderBy('code')->get()
        )]]);
    }

    public function index(ProblemRequest $request, ForemanTeam $team): JsonResponse
    {
        $project = $request->project();

        return response()->json(['data' => [
            'open' => $this->problems->open($project, $request->day()),
            'settled' => $this->problems->corrections($project, $request->day())->map(static fn (AttendanceCorrection $c): array => [
                'id' => $c->public_id,
                ...WorkerInfo::of($c->punch_no, $c->employee, $c->supplierWorker),
                'kind' => $c->kind->value,
                'in_at' => $c->in_at?->toIso8601String(),
                'out_at' => $c->out_at?->toIso8601String(),
                'reason' => $c->reason,
                'by' => $c->author?->name,
                'at' => $c->created_at->toIso8601String(),
            ]),
            'unknown' => $team->unknown($project, $request->day()),
        ]]);
    }

    public function store(ProblemRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $done = $this->problems->settle($user, $request->project(), $request->day(), (string) $request->validated('punch_no'),
            CorrectionKind::from((string) $request->validated('kind')), $request->times(), (string) $request->validated('reason'));
        if (! $done) {
            throw ValidationException::withMessages(['punch_no' => 'This problem is not open any more. Open the page again.']);
        }

        return response()->noContent();
    }

    public function destroy(Request $request, AttendanceCorrection $correction): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->projects($user, ManpowerAccess::CORRECT)->whereKey($correction->project_id)->exists(), 403);
        $this->problems->undo($user, $correction);

        return response()->noContent();
    }
}
