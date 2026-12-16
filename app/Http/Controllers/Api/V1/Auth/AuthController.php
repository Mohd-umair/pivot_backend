<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\MeResource;
use App\Models\User;
use App\Services\Auth\LoginService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * SPA cookie authentication (Laravel Sanctum). The browser first calls
 * GET /sanctum/csrf-cookie, then POSTs credentials here. No tokens are
 * stored in the browser; the session cookie is HttpOnly.
 */
final class AuthController extends Controller
{
    public function __construct(
        private readonly LoginService $login,
        private readonly PermissionResolver $permissions,
    ) {}

    public function login(LoginRequest $request): MeResource
    {
        /** @var string $email */
        $email = $request->validated('email');
        /** @var string $password */
        $password = $request->validated('password');

        $user = $this->login->attempt($email, $password, $request->ip());

        // Prevent session fixation.
        $request->session()->regenerate();

        return new MeResource($user, $this->permissions->for($user));
    }

    public function logout(Request $request): Response
    {
        $this->login->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request): MeResource
    {
        /** @var User $user */
        $user = $request->user();

        return new MeResource($user, $this->permissions->for($user));
    }

    public function changePassword(ChangePasswordRequest $request): MeResource
    {
        /** @var User $user */
        $user = $request->user();
        /** @var string $password */
        $password = $request->validated('password');

        $user->password = $password;
        $user->forceFill(['must_change_password' => false])->save();

        // Sign out every other device that used the old password.
        Auth::guard('web')->logoutOtherDevices($password);
        $request->session()->regenerate();

        activity('security')->performedOn($user)->causedBy($user)->event('password_changed')->log('Password changed');

        return new MeResource($user, $this->permissions->for($user));
    }
}
