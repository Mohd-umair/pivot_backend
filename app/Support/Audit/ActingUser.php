<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Models\User;
use Closure;
use Spatie\Activitylog\Support\CauserResolver;

/**
 * Attributes work done in a queued job to the user who started it
 * (created_by / updated_by and the activity log causer) WITHOUT logging that
 * user in: logging in would switch on ProjectScope for them inside the job.
 */
final class ActingUser
{
    private static ?int $id = null;

    public static function id(): ?int
    {
        return self::$id;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(?User $user, Closure $callback): mixed
    {
        $previous = self::$id;
        self::$id = $user?->id;

        try {
            return app(CauserResolver::class)->withCauser($user, $callback);
        } finally {
            self::$id = $previous;
        }
    }
}
