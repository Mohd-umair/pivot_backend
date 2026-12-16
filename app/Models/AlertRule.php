<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AlertChannel;
use App\Enums\AlertEvent;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * "Email <roles> about <event> <days_before> days ahead." Recipients are ROLES
 * (resolved per project at send time), so no person or role name is in code.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property AlertEvent $event
 * @property int $days_before
 * @property AlertChannel $channel
 * @property list<int> $recipient_role_ids
 * @property bool $is_active
 * @property Carbon|null $updated_at
 */
#[Fillable(['company_id', 'event', 'days_before', 'channel', 'recipient_role_ids', 'is_active'])]
class AlertRule extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['days_before' => 30, 'channel' => 'mail', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'event' => AlertEvent::class,
            'channel' => AlertChannel::class,
            'days_before' => 'integer',
            'recipient_role_ids' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected function auditLogName(): string
    {
        return 'settings';
    }
}
