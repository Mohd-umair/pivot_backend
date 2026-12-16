<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\Dashboard\DashboardSummaryProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\DashboardSummaryRequest;
use App\Http\Resources\DashboardSummaryResource;
use App\Models\User;
use App\Services\Compliance\ComplianceService;
use Illuminate\Http\JsonResponse;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardSummaryProvider $summary,
        private readonly ComplianceService $compliance,
    ) {}

    /** "Needs action" lists: overdue / due-soon refreshers, expiring certificates and IDs. */
    public function alerts(DashboardSummaryRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->compliance->alerts($request->project()?->id)]);
    }

    public function summary(DashboardSummaryRequest $request): DashboardSummaryResource
    {
        /** @var User $user */
        $user = $request->user();

        return new DashboardSummaryResource(
            $this->summary->summarise($user, $request->project()?->id)
        );
    }
}
