<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\OrgChart;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrgChart\RequirementRequest;
use App\Http\Requests\OrgChart\SaveRequirementRequest;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\OrgChart\StaffRequirement;
use Illuminate\Http\JsonResponse;

/** How many posts of each designation a project needs; saving the numbers makes its chart. */
final class StaffRequirementController extends Controller
{
    public function __construct(private readonly StaffRequirement $requirement) {}

    public function show(RequirementRequest $request, ManpowerAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = $request->project();

        return response()->json(['data' => [
            'rows' => $this->requirement->rows($project),
            'can_edit' => $access->can($user, 'org-chart.requirement.edit', $project->id),
            'most' => StaffRequirement::MOST,
        ]]);
    }

    public function update(SaveRequirementRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->requirement->save($request->project(), $request->needs())]);
    }
}
