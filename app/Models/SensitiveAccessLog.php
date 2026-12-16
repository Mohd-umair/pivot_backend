<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SensitiveAction;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only: rows can be created but never updated or deleted from code.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $employee_id
 * @property SensitiveAction $action
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $context
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read Employee|null $employee
 */
#[Fillable(['user_id', 'employee_id', 'action', 'ip_address', 'user_agent', 'context'])]
class SensitiveAccessLog extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'action' => SensitiveAction::class,
            'context' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Sensitive access logs are append-only.'));
        static::deleting(static fn () => throw new LogicException('Sensitive access logs are append-only.'));
    }
}
