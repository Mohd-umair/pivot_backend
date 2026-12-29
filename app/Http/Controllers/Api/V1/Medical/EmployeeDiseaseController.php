<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medical;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medical\DiseaseRequest;
use App\Http\Resources\Medical\DiseaseResource;
use App\Models\Employee;
use App\Models\EmployeeDisease;
use App\Models\User;
use App\Services\Medical\MedicalRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Chronic and occupational diseases of one employee: active first. Reads are logged. */
final class EmployeeDiseaseController extends Controller
{
    public function __construct(
        private readonly MedicalRecordService $medical,
        private readonly SensitiveAccessLogger $accessLog,
    ) {}

    public function index(Request $request, Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('medical.diseases.view', $employee);
        /** @var User $user */
        $user = $request->user();
        $this->accessLog->record(SensitiveAction::ViewMedical, $user, $employee, $request, ['section' => 'diseases']);

        return DiseaseResource::collection(
            $employee->diseases()->with('diseaseType')
                ->orderByDesc('is_active')->orderByDesc('diagnosed_on')->orderByDesc('id')->get()
        );
    }

    public function store(DiseaseRequest $request, Employee $employee): JsonResponse
    {
        $disease = $this->medical->addDisease($employee, $request->payload());

        return (new DiseaseResource($disease->load('diseaseType')))->response()->setStatusCode(201);
    }

    public function update(DiseaseRequest $request, Employee $employee, EmployeeDisease $disease): DiseaseResource
    {
        return new DiseaseResource($this->medical->updateDisease($disease, $request->payload())->load('diseaseType'));
    }

    public function destroy(Employee $employee, EmployeeDisease $disease): Response
    {
        Gate::authorize('medical.diseases.delete', $employee);
        $this->medical->deleteDisease($disease);

        return response()->noContent();
    }
}
