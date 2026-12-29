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
 * A month of a project, confirmed by the site. It is closed until someone opens it again.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property string $month 2026-12
 * @property array<string, mixed> $record the month as it was confirmed (MonthRecord)
 * @property string|null $note
 * @property Carbon|null $reopened_at null = closed
 * @property int|null $reopened_by
 * @property string|null $reopen_reason
 * @property-read User|null $reopener
 * @property Carbon $created_at
 * @property-read User|null $author
 */
#[Fillable(['project_id', 'month', 'record', 'note'])]
class ManpowerMonth extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected $table = 'manpower_months';

    protected function casts(): array
    {
        return ['record' => 'array', 'reopened_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
