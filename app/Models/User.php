<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Access is resolved from user_role_assignments by
 * App\Contracts\Auth\PermissionResolver, not from spatie's model_has_roles,
 * because assignments are per project and can expire.
 *
 * Security-relevant columns (is_active, failed_login_attempts, locked_until)
 * are deliberately NOT fillable: only services change them.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property string $name
 * @property string $email
 * @property string|null $designation job title
 * @property int|null $employee_id the employee this account was filled from
 * @property string $password
 * @property bool $is_active
 * @property bool $must_change_password
 * @property int $failed_login_attempts
 * @property Carbon|null $locked_until
 * @property Carbon|null $last_login_at
 */
#[Fillable(['company_id', 'name', 'email', 'designation', 'employee_id', 'password'])]
#[Hidden(['id', 'password', 'remember_token', 'failed_login_attempts', 'locked_until', 'last_login_ip'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasPublicId, LogsActivity, Notifiable, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> Mirrors the column defaults so new models are complete. */
    protected $attributes = [
        'is_active' => true,
        'must_change_password' => false,
        'designation' => null,
        'employee_id' => null,
        'failed_login_attempts' => 0,
        'locked_until' => null,
        'last_login_at' => null,
        'deleted_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'failed_login_attempts' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return HasMany<UserRoleAssignment, $this> */
    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRoleAssignment::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'designation', 'employee_id', 'is_active', 'must_change_password'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('access');
    }
}
