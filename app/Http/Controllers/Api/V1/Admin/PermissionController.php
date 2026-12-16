<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Contracts\Auth\PermissionCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * The permission catalog grouped by module, for the role editor's matrix.
 */
final class PermissionController extends Controller
{
    public function __invoke(PermissionCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => $catalog->grouped()]);
    }
}
