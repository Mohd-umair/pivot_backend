<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Menu\MenuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/me/menu: the sidebar tree the signed-in user may see.
 * Angular calls it after login and on page refresh. Hiding an item is only
 * for the UI: every API route still checks its own permission.
 */
final class MenuController extends Controller
{
    public function __construct(private readonly MenuService $menu) {}

    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $this->menu->forUser($user)]);
    }
}
