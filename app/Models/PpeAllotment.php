<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * PPE the central store sent to a project on one day, with its lines.
 *
 * @property int $project_id
 * @property Carbon $allotted_on
 * @property string|null $reference
 * @property string|null $remarks
 */
#[Fillable(['project_id', 'allotted_on', 'reference', 'remarks'])]
class PpeAllotment extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['allotted_on' => 'date'];
    }

    /** @return HasMany<PpeAllotmentItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PpeAllotmentItem::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    protected function auditLogName(): string
    {
        return 'hse';
    }
}
