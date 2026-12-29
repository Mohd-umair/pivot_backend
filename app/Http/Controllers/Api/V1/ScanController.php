<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Hse\HelmetScanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * GET /scan/{code}: public, rate limited. Without a session it answers the
 * limited view; with one (and qr.tags.scan on the worker's project) the emergency
 * card. An inactive, locked or not-yet-onboarded account counts as anonymous.
 */
final class ScanController extends Controller
{
    public function __invoke(Request $request, string $code, HelmetScanService $scans): JsonResponse
    {
        $result = $scans->scan($code, $this->scanner(), $request);

        if ($result === null) {
            return response()->json([
                'access' => 'invalid',
                'message' => 'This helmet tag is invalid or has been revoked.',
            ], 404);
        }

        return response()->json(['data' => $result], 200, ['Cache-Control' => 'no-store, private']);
    }

    private function scanner(): ?User
    {
        $user = Auth::guard('sanctum')->user();

        if (! $user instanceof User || ! $user->is_active || $user->must_change_password || $user->isLocked()) {
            return null;
        }

        return $user;
    }
}
