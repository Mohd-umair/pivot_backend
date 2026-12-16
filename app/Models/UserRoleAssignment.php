<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * "User X holds role Y on project Z (NULL = all projects) from A to B."
 *
 * @property int $id
 * @property int $user_id
 * @property int $role_id
 * @property int|null $project_id
 * @property Carbon|null $valid_from
 * @property Carbon|null $valid_to
 * @property-read Role $role
 */
#[Fillable(['user_id', 'role_id', 'project_id', 'valid_from', 'valid_to', 'granted_by'])]
class UserRoleAssignment extends Model
{
    use HasPublicId, LogsActivity, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_to' => 'date',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class)->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Only assignments in force today, on an active role.
     *
     * @param  Builder<UserRoleAssignment>  $query
     */
    public function scopeCurrent(Builder $query, ?CarbonImmutable $today = null): void
    {
        $date = ($today ?? CarbonImmutable::now(config('induction.timezone')))->toDateString();

        $query
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhereDate('valid_from', '<=', $date))
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $date))
            ->whereHas('role', fn (Builder $q) => $q->where('is_active', true));
    }

    /** Same rule as scopeCurrent, for a loaded row (expects `role` to be loaded). */
    public function isCurrent(?CarbonImmutable $today = null): bool
    {
        $date = ($today ?? CarbonImmutable::now(config('induction.timezone')))->toDateString();

        return $this->role->is_active
            && ($this->valid_from === null || $this->valid_from->toDateString() <= $date)
            && ($this->valid_to === null || $this->valid_to->toDateString() >= $date);
    }

    /** A current, company-wide grant of the system role = this user is a Super Admin. */
    public function grantsSuperAdmin(): bool
    {
        return $this->project_id === null && $this->role->is_system && $this->isCurrent();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['user_id', 'role_id', 'project_id', 'valid_from', 'valid_to'])
            ->useLogName('access');
    }
}
