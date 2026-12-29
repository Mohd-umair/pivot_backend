<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medical;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medical\HealthRegisterRequest;
use App\Http\Resources\Medical\HealthRegisterResource;
use App\Models\Employee;
use App\Models\User;
use App\Services\Medical\MedicalRecordService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The employee's health register: `data` is null until the nurse opens one. */
final class HealthRegisterController extends Controller
{
    public function __construct(
        private readonly MedicalRecordService $medical,
        private readonly SensitiveAccessLogger $accessLog,
    ) {}

    public function show(Request $request, Employee $employee): JsonResponse
    {
        Gate::authorize('medical.register.view', $employee);
        /** @var User $user */
        $user = $request->user();
        $this->accessLog->record(SensitiveAction::ViewMedical, $user, $employee, $request, ['section' => 'health_register']);

        $register = $employee->healthRegister()->with('file')->first();

        return response()->json(['data' => $register === null ? null : new HealthRegisterResource($register)]);
    }

    public function update(HealthRegisterRequest $request, Employee $employee): HealthRegisterResource
    {
        return new HealthRegisterResource($this->medical->saveRegister($employee, $request->payload()));
    }
}
