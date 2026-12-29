<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * A role is DATA: created, cloned, edited and deactivated in the Admin UI.
 * Code never checks a role name; it checks permissions only.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property string|null $description
 * @property string $colour
 * @property bool $is_system
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 */
class Role extends SpatieRole
{
    use HasPublicId, LogsActivity, SoftDeletes, TracksAuthor;

    /** @var list<string> */
    protected $guarded = ['id', 'public_id', 'is_system'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'colour' => '#0B2A4A',
        'is_system' => false,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Why this save happens; written into the activity it logs, never stored on the role. */
    public ?string $changeReason = null;

    public function beforeActivityLogged(Activity $activity, string $eventName): void
    {
        if ($this->changeReason !== null) {
            $activity->properties = collect($activity->properties)->put('reason', $this->changeReason);
        }
    }

    /** @return HasMany<UserRoleAssignment, $this> */
    public function assignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class);
    }

    /** @param Builder<Role> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'description', 'colour', 'is_active'])
            ->logOnlyDirty()
            ->useLogName('access');
    }
}
