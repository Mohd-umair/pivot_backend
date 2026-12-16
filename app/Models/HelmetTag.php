<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HelmetTagStatus;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\HelmetTagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Helmet QR tag. The QR encodes only <qr_base_url>/<tag_code>: no personal
 * data. One active tag per employee; a lost helmet gets a new code and the
 * old one answers "invalid tag".
 *
 * @property int $id
 * @property int $employee_id
 * @property string $tag_code
 * @property HelmetTagStatus $status
 * @property Carbon|null $issued_at
 * @property Carbon|null $printed_at
 * @property Carbon|null $revoked_at
 */
#[Fillable(['employee_id', 'tag_code', 'status', 'issued_at', 'printed_at', 'revoked_at'])]
class HelmetTag extends Model
{
    /** @use HasFactory<HelmetTagFactory> */
    use AuditsChanges, HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active', 'printed_at' => null, 'revoked_at' => null];

    protected function casts(): array
    {
        return [
            'status' => HelmetTagStatus::class,
            'issued_at' => 'datetime',
            'printed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @param Builder<HelmetTag> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', HelmetTagStatus::Active->value);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    protected function auditLogName(): string
    {
        return 'hse';
    }
}
