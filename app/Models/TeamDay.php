<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TeamDayStatus;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasWorkDate;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A foreman's team of one day, sent to the engineer.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property int $foreman_id
 * @property Carbon $work_date
 * @property TeamDayStatus $status
 * @property Carbon $sent_at
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $note
 * @property-read Project $project
 * @property-read User $foreman
 * @property-read User|null $reviewer
 */
#[Fillable(['project_id', 'foreman_id', 'work_date', 'status', 'sent_at', 'reviewed_by', 'reviewed_at', 'note'])]
class TeamDay extends Model
{
    use HasPublicId, HasWorkDate, SoftDeletes, TracksAuthor;

    protected $table = 'manpower_team_days';

    protected function casts(): array
    {
        return ['work_date' => 'date', 'status' => TeamDayStatus::class, 'sent_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function foreman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'foreman_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    /** @return HasMany<TeamDayStep, $this> newest first */
    public function steps(): HasMany
    {
        return $this->hasMany(TeamDayStep::class)->orderByDesc('id');
    }
}
