<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medical;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medical\ScreeningRequest;
use App\Http\Resources\Medical\ScreeningResource;
use App\Models\Employee;
use App\Models\MedicalScreening;
use App\Models\User;
use App\Services\Medical\MedicalRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Medical screenings of one employee, newest first. Reading needs
 * medical.screenings.view on the employee's project and is logged.
 */
final class EmployeeScreeningController extends Controller
{
    public function __construct(
        private readonly MedicalRecordService $medical,
        private readonly SensitiveAccessLogger $accessLog,
    ) {}

    public function index(Request $request, Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('medical.screenings.view', $employee);
        /** @var User $user */
        $user = $request->user();
        $this->accessLog->record(SensitiveAction::ViewMedical, $user, $employee, $request, ['section' => 'screenings']);

        return ScreeningResource::collection(
            $employee->medicalScreenings()->with('project')->orderByDesc('screened_on')->orderByDesc('id')->get()
        );
    }

    public function store(ScreeningRequest $request, Employee $employee): JsonResponse
    {
        $screening = $this->medical->addScreening($employee, $request->payload());

        return (new ScreeningResource($screening->load('project')))->response()->setStatusCode(201);
    }

    public function update(ScreeningRequest $request, Employee $employee, MedicalScreening $medicalScreening): ScreeningResource
    {
        return new ScreeningResource($this->medical->updateScreening($medicalScreening, $request->payload())->load('project'));
    }

    public function destroy(Employee $employee, MedicalScreening $medicalScreening): Response
    {
        Gate::authorize('medical.screenings.delete', $employee);
        $this->medical->deleteScreening($medicalScreening);

        return response()->noContent();
    }
}
