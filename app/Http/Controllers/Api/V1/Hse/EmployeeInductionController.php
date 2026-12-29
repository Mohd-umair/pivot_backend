<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\InductionRequest;
use App\Http\Resources\Hse\InductionResource;
use App\Models\Employee;
use App\Models\Induction;
use App\Services\Hse\InductionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Inductions of one worker, newest first. Each action has its own permission (safety.inductions.*). */
final class EmployeeInductionController extends Controller
{
    public function __construct(private readonly InductionService $inductions) {}

    public function index(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('safety.inductions.view', $employee);

        return InductionResource::collection(
            $employee->inductions()->with('project:id,public_id,code,name')
                ->orderByDesc('conducted_on')->orderByDesc('id')->get()
        );
    }

    public function store(InductionRequest $request, Employee $employee): JsonResponse
    {
        /** @var array{induction_type: string, conducted_on: string, conducted_by?: string|null} $data */
        $data = $request->payload();
        $induction = $this->inductions->record($employee, $data);

        return (new InductionResource($induction->load('project')))->response()->setStatusCode(201);
    }

    public function update(InductionRequest $request, Employee $employee, Induction $induction): InductionResource
    {
        return new InductionResource($this->inductions->update($induction, $request->payload())->load('project'));
    }

    public function destroy(Employee $employee, Induction $induction): Response
    {
        Gate::authorize('safety.inductions.delete', $employee);
        $this->inductions->delete($induction);

        return response()->noContent();
    }
}
