<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AttendanceSyncStatus;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One copy of the latest BioTime punches into the app.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property AttendanceSyncStatus $status
 * @property array<string, int>|null $counts
 * @property string|null $message
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
#[Fillable(['company_id', 'status', 'counts', 'message', 'started_at', 'finished_at'])]
class AttendanceSync extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'queued'];

    protected function casts(): array
    {
        return [
            'status' => AttendanceSyncStatus::class,
            'counts' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
