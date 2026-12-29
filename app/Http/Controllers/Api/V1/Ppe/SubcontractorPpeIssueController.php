<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeAllotmentListRequest;
use App\Http\Requests\Ppe\SubcontractorPpeIssueRequest;
use App\Http\Resources\Ppe\SubcontractorPpeIssueResource;
use App\Models\PpeIssue;
use App\Models\Project;
use App\Models\Subcontractor;
use App\Models\User;
use App\Services\Hse\PpeIssueService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * PPE given to subcontractor workers (not in the employee list). Reading:
 * ppe.subcontractors.view on the project; giving, changing, deleting: .add, .edit, .delete there.
 */
final class SubcontractorPpeIssueController extends Controller
{
    private const array WITH = ['project', 'reason', 'subcontractor', 'items.item', 'items.variant'];

    public function __construct(
        private readonly PpeIssueService $ppe,
        private readonly PermissionResolver $permissions,
    ) {}

    public function index(PpeAllotmentListRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $projectIds = $this->permissions->for($user)->projectIdsWith('ppe.subcontractors.view');
        $like = $request->likePattern();

        return SubcontractorPpeIssueResource::collection(
            PpeIssue::query()
                ->whereNull('employee_id')
                ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('project_id', $projectIds))
                ->when($request->project(), fn (Builder $q, Project $p) => $q->where('project_id', $p->id))
                ->when($like !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('worker_name', 'like', $like)
                    ->orWhere('worker_id_no', 'like', $like)
                    ->orWhereIn('subcontractor_id', Subcontractor::withTrashed()->where('name', 'like', $like)->select('id'))))
                ->with(self::WITH)
                ->orderByDesc('issued_on')->orderByDesc('id')
                ->paginate($request->perPage())->withQueryString()
        );
    }

    /** Company names already used, for the form's suggestions. */
    public function companies(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('ppe.subcontractors.view'), 403);

        return response()->json(['data' => Subcontractor::query()
            ->where('is_active', true)->orderBy('name')
            ->get(['public_id', 'name'])
            ->map(fn (Subcontractor $s): array => ['id' => $s->public_id, 'name' => $s->name])
            ->all()]);
    }

    public function store(SubcontractorPpeIssueRequest $request): JsonResponse
    {
        /** @var array{issue_type: string, issued_on: string, items: list<array{ppe_item_id: int, qty: int}>, subcontractor: string, worker_name: string} $data */
        $data = $request->payload();
        $issue = $this->ppe->issueToSubcontractor($request->projectId(), $data);

        return (new SubcontractorPpeIssueResource($issue->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function update(SubcontractorPpeIssueRequest $request, PpeIssue $ppeIssue): SubcontractorPpeIssueResource
    {
        abort_unless($ppeIssue->employee_id === null, 404);

        return new SubcontractorPpeIssueResource($this->ppe->update($ppeIssue, $request->payload())->refresh()->load(self::WITH));
    }

    public function destroy(Request $request, PpeIssue $ppeIssue): Response
    {
        abort_unless($ppeIssue->employee_id === null, 404);
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->can('ppe.subcontractors.delete', $ppeIssue->project_id), 403);
        $this->ppe->delete($ppeIssue);

        return response()->noContent();
    }
}
