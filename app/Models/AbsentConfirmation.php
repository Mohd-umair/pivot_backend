<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasWorkDate;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * The absent list of a project and day, as it was when someone confirmed it.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property Carbon $work_date
 * @property list<array{punch_no: string, name: string, trade: string|null, supplier: string|null}> $people
 * @property Carbon $created_at
 * @property-read User|null $author
 */
#[Fillable(['project_id', 'work_date', 'people'])]
class AbsentConfirmation extends Model
{
    use HasPublicId, HasWorkDate, SoftDeletes, TracksAuthor;

    protected $table = 'manpower_absent_confirmations';

    protected function casts(): array
    {
        return ['work_date' => 'date', 'people' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
