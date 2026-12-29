<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medical;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\ScreeningType;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Resources\Medical\ScreeningResource;
use App\Models\Employee;
use App\Models\MedicalScreening;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * "Summary only" (medical.summary.view, e.g. HSE Manager): the latest screening of
 * each type with its date and fit / unfit result. No observations, diseases
 * or files. Logged like any medical read.
 */
final class MedicalSummaryController extends Controller
{
    public function __construct(private readonly SensitiveAccessLogger $accessLog) {}

    public function __invoke(Request $request, Employee $employee): JsonResponse
    {
        Gate::authorize('medical.summary.view', $employee);
        /** @var User $user */
        $user = $request->user();
        $this->accessLog->record(SensitiveAction::ViewMedical, $user, $employee, $request, ['section' => 'summary']);

        $latest = $employee->medicalScreenings()
            ->orderByDesc('screened_on')->orderByDesc('id')
            ->get(['id', 'screening_type', 'screened_on', 'result'])
            ->unique(fn (MedicalScreening $s): string => $s->screening_type->value);

        $data = [];
        foreach (ScreeningType::cases() as $type) {
            $screening = $latest->first(fn (MedicalScreening $s): bool => $s->screening_type === $type);
            $data[$type->value] = $screening === null ? null : ScreeningResource::summary($screening);
        }

        return response()->json(['data' => $data]);
    }
}
