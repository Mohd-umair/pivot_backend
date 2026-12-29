<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TeamDayStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One send, approval or return of a team day. Only added, never changed.
 *
 * @property int $id
 * @property int $team_day_id
 * @property TeamDayStatus $step
 * @property int $people
 * @property string|null $note
 * @property int $user_id
 * @property Carbon $created_at
 * @property-read User $user
 */
#[Fillable(['team_day_id', 'step', 'people', 'note', 'user_id', 'created_at'])]
class TeamDayStep extends Model
{
    public $timestamps = false;

    protected $table = 'manpower_team_day_steps';

    protected function casts(): array
    {
        return ['step' => TeamDayStatus::class, 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
