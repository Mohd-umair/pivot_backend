<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\ViolationRequest;
use App\Http\Resources\Hse\ViolationResource;
use App\Models\Employee;
use App\Models\HseViolation;
use App\Services\Hse\ViolationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** HSE violations of one worker, newest first. */
final class EmployeeViolationController extends Controller
{
    public function __construct(private readonly ViolationService $violations) {}

    public function index(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('safety.violations.view', $employee);

        return ViolationResource::collection(
            $employee->violations()->with(['project:id,public_id,code,name', 'violationType'])
                ->orderByDesc('occurred_on')->orderByDesc('id')->get()
        );
    }

    public function store(ViolationRequest $request, Employee $employee): JsonResponse
    {
        /** @var array{violation_type_id: int, occurred_on: string, warning_level?: string|null, description?: string|null, action_taken?: string|null, reported_by?: string|null} $data */
        $data = $request->payload();
        $violation = $this->violations->record($employee, $data);

        return (new ViolationResource($violation->load(['project', 'violationType'])))->response()->setStatusCode(201);
    }

    public function update(ViolationRequest $request, Employee $employee, HseViolation $violation): ViolationResource
    {
        return new ViolationResource($this->violations->update($violation, $request->payload())->load(['project', 'violationType']));
    }

    public function destroy(Employee $employee, HseViolation $violation): Response
    {
        Gate::authorize('safety.violations.delete', $employee);
        $this->violations->delete($violation);

        return response()->noContent();
    }
}
