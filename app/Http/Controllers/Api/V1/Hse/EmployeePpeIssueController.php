<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\PpeIssueRequest;
use App\Http\Resources\Hse\PpeIssueResource;
use App\Models\Employee;
use App\Models\PpeIssue;
use App\Services\Hse\PpeIssueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** PPE issued to one worker, newest first. Reading needs ppe.given.view or safety.worker-ppe.view, writing ppe.given.add / edit / delete. */
final class EmployeePpeIssueController extends Controller
{
    public function __construct(private readonly PpeIssueService $ppe) {}

    public function index(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('viewPpe', $employee);

        return PpeIssueResource::collection(
            $employee->ppeIssues()->with(['project:id,public_id,code,name', 'reason', 'items.item', 'items.variant'])
                ->orderByDesc('issued_on')->orderByDesc('id')->get()
        );
    }

    public function store(PpeIssueRequest $request, Employee $employee): JsonResponse
    {
        /** @var array{issue_type: string, issued_on: string, items: list<array{ppe_item_id: int, qty: int, size?: string|null}>} $data */
        $data = $request->payload();
        $issue = $this->ppe->issue($employee, $data);

        return (new PpeIssueResource($issue->load(['project', 'reason', 'items.item', 'items.variant'])))->response()->setStatusCode(201);
    }

    public function update(PpeIssueRequest $request, Employee $employee, PpeIssue $ppeIssue): PpeIssueResource
    {
        return new PpeIssueResource($this->ppe->update($ppeIssue, $request->payload())->load(['project', 'reason', 'items.item', 'items.variant']));
    }

    public function destroy(Employee $employee, PpeIssue $ppeIssue): Response
    {
        Gate::authorize('ppe.given.delete', $employee);
        $this->ppe->delete($ppeIssue);

        return response()->noContent();
    }
}
