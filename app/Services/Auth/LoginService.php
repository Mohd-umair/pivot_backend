<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Session login with account lockout.
 *
 * Every failure returns the SAME message so attackers cannot tell whether an
 * email exists, is inactive or is locked (no user enumeration). A dummy hash
 * check runs for unknown emails so response time does not leak it either.
 */
final readonly class LoginService
{
    public const string FAILED_MESSAGE = 'These credentials do not match our records, or the account is locked.';

    public function __construct(
        private StatefulGuard $guard,
        private Hasher $hasher,
        private int $maxAttempts,
        private int $lockoutMinutes,
    ) {}

    /** @throws ValidationException */
    public function attempt(string $email, string $password, ?string $ip): User
    {
        $user = User::query()->where('email', Str::lower(trim($email)))->first();

        if ($user === null) {
            // Equalise timing with the "wrong password" path.
            $this->hasher->check($password, '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
            $this->fail();
        }

        if (! $user->is_active || $user->isLocked()) {
            $this->fail();
        }

        if (! $this->hasher->check($password, $user->password)) {
            $this->registerFailure($user);
            $this->fail();
        }

        if ($this->hasher->needsRehash($user->password)) {
            $user->password = $password; // 'hashed' cast re-hashes
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => Carbon::now(),
            'last_login_ip' => $ip,
        ])->saveQuietly();

        $this->guard->login($user);

        return $user;
    }

    public function logout(): void
    {
        $this->guard->logout();
    }

    private function registerFailure(User $user): void
    {
        $attempts = $user->failed_login_attempts + 1;

        if ($attempts >= $this->maxAttempts) {
            $user->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => Carbon::now()->addMinutes($this->lockoutMinutes),
            ])->saveQuietly();

            activity('security')->performedOn($user)->event('locked')->log('Account locked after repeated failed logins');

            return;
        }

        $user->forceFill(['failed_login_attempts' => $attempts])->saveQuietly();
    }

    /** @throws ValidationException */
    private function fail(): never
    {
        throw ValidationException::withMessages(['email' => [self::FAILED_MESSAGE]]);
    }
}
