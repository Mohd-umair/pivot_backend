<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Users flagged must_change_password (new accounts, admin resets) can only
 * read /me, change their password or log out until they set a new one.
 */
final class EnsurePasswordIsFresh
{
    private const array ALLOWED_ROUTES = ['api.v1.auth.me', 'api.v1.auth.logout', 'api.v1.auth.password'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->must_change_password && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            return response()->json([
                'message' => 'You must change your password before continuing.',
                'code' => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }
}
