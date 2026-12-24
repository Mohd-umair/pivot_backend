<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeBulkIssueRequest;
use App\Http\Requests\Ppe\PpeWorkerListRequest;
use App\Http\Resources\Employees\EmployeeListResource;
use App\Models\Employee;
use App\Models\User;
use App\Queries\PpeWorkerQuery;
use App\Queries\WorkerFilterOptions;
use App\Services\Ppe\PpeRegister;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Step 1 of Issue PPE: the workers the user may give PPE to, to tick one or many. */
final class PpeWorkerController extends Controller
{
    public function __construct(private readonly PpeWorkerQuery $workers) {}

    public function index(PpeWorkerListRequest $request): AnonymousResourceCollection
    {
        return EmployeeListResource::collection(
            $this->query($request)
                ->with(['position:id,public_id,title', 'currentProject:id,public_id,code,name', 'compliance'])
                ->paginate($request->perPage())->withQueryString()
        );
    }

    /** "Select all": ids of the first matching workers one save can hold, and how many match in all. */
    public function ids(PpeWorkerListRequest $request): JsonResponse
    {
        $query = $this->query($request);

        return response()->json(['data' => [
            'total' => (clone $query)->count(),
            'ids' => $query->limit(PpeBulkIssueRequest::MAX_WORKERS)->pluck('public_id')->all(),
            'limit' => PpeBulkIssueRequest::MAX_WORKERS,
        ]]);
    }

    /** Project and position choices for the filters. */
    public function filters(Request $request, WorkerFilterOptions $options, PpeRegister $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->canIssue($user), 403);

        return response()->json(['data' => $options->for($user, ...PpeRegister::ISSUE_PERMISSIONS)]);
    }

    /** @return Builder<Employee> */
    private function query(PpeWorkerListRequest $request): Builder
    {
        /** @var User $user */
        $user = $request->user();

        return $this->workers->filtered($user, $request->workerFilter(), $request->filters());
    }
}
