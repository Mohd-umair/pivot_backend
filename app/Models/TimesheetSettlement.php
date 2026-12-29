<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Someone looked at the differences of one worker and gave the reason. It holds only as long as the differences stay the same.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property string $month 2026-12
 * @property int $labour_supplier_id
 * @property string $punch_no
 * @property list<array{int, string, int|null, int|null}> $differences day, kind, their minutes, our minutes
 * @property string $reason
 * @property Carbon $created_at
 * @property-read User|null $author
 */
#[Fillable(['project_id', 'labour_supplier_id', 'month', 'punch_no', 'differences', 'reason'])]
class TimesheetSettlement extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected $table = 'manpower_timesheet_settlements';

    protected function casts(): array
    {
        return ['differences' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
