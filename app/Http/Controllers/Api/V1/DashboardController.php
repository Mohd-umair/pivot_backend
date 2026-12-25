<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\Dashboard\DashboardSummaryProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dashboard\DashboardSummaryRequest;
use App\Http\Resources\DashboardSummaryResource;
use App\Models\User;
use App\Services\Dashboard\DashboardAlerts;
use Illuminate\Http\JsonResponse;

final class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardSummaryProvider $summary,
        private readonly DashboardAlerts $alerts,
    ) {}

    /** What needs doing, by what the user may see: refreshers, certificates, IDs, screenings and PPE. */
    public function alerts(DashboardSummaryRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->alerts->for($user, $request->project()?->id)]);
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
