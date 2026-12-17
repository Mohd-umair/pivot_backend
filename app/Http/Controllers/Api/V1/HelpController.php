<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\User;
use App\Services\Help\HelpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * In-app help built from the signed-in user's permissions (config/help.php).
 *
 * GET /api/v1/me/help              every page the user can do something on
 * GET /api/v1/me/help/{page}       one page; ?project=<public id> narrows it
 *                                  to what the user may do on that project
 */
final class HelpController extends Controller
{
    public function __construct(private readonly HelpService $help) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->help->everything($user)]);
    }

    public function show(Request $request, string $page): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $help = $this->help->forPage($user, $page, $this->project($request));
        abort_if($help === null, 404, 'No help for this page.');

        return response()->json(['data' => $help]);
    }

    private function project(Request $request): ?Project
    {
        $id = $request->query('project');
        if ($id === null || $id === '') {
            return null;
        }

        $project = is_string($id) ? Project::query()->where('public_id', $id)->first() : null;
        if ($project === null) {
            throw ValidationException::withMessages(['project' => 'Unknown project.']);
        }

        return $project;
    }
}
