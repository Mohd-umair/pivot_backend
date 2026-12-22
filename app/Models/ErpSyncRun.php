<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ErpSyncStatus;
use App\Enums\ErpSyncTrigger;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One ERP employee sync: who or what started it, its counts and outcome.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property ErpSyncTrigger $trigger
 * @property ErpSyncStatus $status
 * @property bool $dry_run
 * @property array<string, int>|null $counts
 * @property string|null $message
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 */
#[Fillable(['company_id', 'trigger', 'status', 'dry_run', 'counts', 'message', 'started_at', 'finished_at'])]
class ErpSyncRun extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'queued',
        'dry_run' => false,
    ];

    protected function casts(): array
    {
        return [
            'trigger' => ErpSyncTrigger::class,
            'status' => ErpSyncStatus::class,
            'dry_run' => 'boolean',
            'counts' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return HasMany<ErpSyncError, $this> */
    public function errors(): HasMany
    {
        return $this->hasMany(ErpSyncError::class);
    }
}
