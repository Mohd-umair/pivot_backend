<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One line of a PPE issue (item, quantity, size). Audited through its parent.
 *
 * @property int $id
 * @property int $ppe_issue_id
 * @property int $ppe_item_id
 * @property int $qty
 * @property string|null $size
 * @property-read PpeItem $item
 */
#[Fillable(['ppe_issue_id', 'ppe_item_id', 'qty', 'size'])]
class PpeIssueItem extends Model
{
    use SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['qty' => 1, 'size' => null];

    protected function casts(): array
    {
        return ['qty' => 'integer'];
    }

    /** @return BelongsTo<PpeIssue, $this> */
    public function issue(): BelongsTo
    {
        return $this->belongsTo(PpeIssue::class, 'ppe_issue_id');
    }

    /** @return BelongsTo<PpeItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(PpeItem::class, 'ppe_item_id')->withTrashed();
    }
}
