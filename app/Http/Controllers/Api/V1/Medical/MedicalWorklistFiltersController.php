<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medical;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Queries\WorkerFilterOptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Project and position choices for the medical worklist's filters. */
final class MedicalWorklistFiltersController extends Controller
{
    public function __invoke(Request $request, WorkerFilterOptions $options): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $options->for($user, 'medical.screenings.view')]);
    }
}
