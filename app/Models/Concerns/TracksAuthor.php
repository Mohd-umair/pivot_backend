<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\Audit\ActingUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Fills the author audit columns from the authenticated user, or from the user
 * a queued job acts for (ActingUser):
 *   created_by  on insert (kept if the caller already set it; "added by")
 *   updated_by  on insert and every update
 *   deleted_by  on soft delete; cleared again on restore
 *
 * A soft delete writes only deleted_at/updated_at in its own query, so
 * deleted_by is written by a second, event-free query right after it.
 * Bulk query-builder updates/deletes bypass model events and so bypass this
 * trait: use them only for machine data (see docs/ARCHITECTURE.md).
 */
trait TracksAuthor
{
    protected static function bootTracksAuthor(): void
    {
        static::creating(static function (Model $model): void {
            $userId = self::currentAuthorId();
            if ($userId !== null) {
                $model->setAttribute('created_by', $model->getAttribute('created_by') ?? $userId);
                $model->setAttribute('updated_by', $userId);
            }
        });

        static::updating(static function (Model $model): void {
            $userId = self::currentAuthorId();
            if ($userId !== null) {
                $model->setAttribute('updated_by', $userId);
            }
        });

        if (! in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            return;
        }

        static::registerModelEvent('trashed', static function (Model $model): void {
            $userId = self::currentAuthorId();
            if ($userId === null) {
                return;
            }

            $columns = ['deleted_by' => $userId, 'updated_by' => $userId];
            $model->newQueryWithoutScopes()->whereKey($model->getKey())->update($columns);
            $model->forceFill($columns)->syncOriginalAttributes(array_keys($columns));
        });

        static::registerModelEvent('restoring', static function (Model $model): void {
            $model->setAttribute('deleted_by', null);
        });
    }

    private static function currentAuthorId(): ?int
    {
        $id = Auth::id() ?? ActingUser::id();

        return $id === null ? null : (int) $id;
    }
}
