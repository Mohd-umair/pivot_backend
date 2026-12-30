<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $public_id
 * @property string $title
 * @property bool $is_active
 * @property bool|null $show_on_chart an admin's choice for the organisation chart; null = App\Services\OrgChart\ChartPeople decides
 * @property int|null $works_under_id the standard structure: the designation this one normally works under; null = the top, or not said yet
 * @property string|null $works_under_source 'draft' = filled in from the sample chart, not checked yet; 'manual' = chosen or confirmed by somebody; null = nobody said yet
 * @property-read Position|null $worksUnder
 */
#[Fillable(['title', 'category', 'is_active', 'show_on_chart', 'works_under_id', 'works_under_source'])]
class Position extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_chart' => 'boolean'];
    }

    /** @return BelongsTo<Position, $this> */
    public function worksUnder(): BelongsTo
    {
        return $this->belongsTo(self::class, 'works_under_id');
    }
}
