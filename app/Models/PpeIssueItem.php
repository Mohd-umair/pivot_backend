<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One line of a PPE issue (item, variant, quantity, size). Audited through its parent.
 * expires_on = issue date + the item's validity (NULL = never expires).
 * It stays when the item's validity changes, unless that is applied to PPE already given (PpeItemUpdater).
 *
 * @property int $id
 * @property int $ppe_issue_id
 * @property int $ppe_item_id
 * @property int|null $ppe_item_variant_id
 * @property int $qty
 * @property string|null $size
 * @property Carbon|null $expires_on
 * @property Carbon|null $returned_on
 * @property-read PpeItem $item
 * @property-read PpeItemVariant|null $variant
 */
#[Fillable(['ppe_issue_id', 'ppe_item_id', 'ppe_item_variant_id', 'qty', 'size', 'expires_on', 'returned_on'])]
class PpeIssueItem extends Model
{
    use SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['qty' => 1, 'size' => null];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'expires_on' => 'date', 'returned_on' => 'date'];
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

    /** @return BelongsTo<PpeItemVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(PpeItemVariant::class, 'ppe_item_variant_id')->withTrashed();
    }
}
