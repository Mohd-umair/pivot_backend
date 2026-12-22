<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One line of a standard kit: an item, optionally a fixed colour / size, and how many.
 *
 * @property int $ppe_kit_id
 * @property int $ppe_item_id
 * @property int|null $ppe_item_variant_id
 * @property int $qty
 * @property int $sort_order
 */
#[Fillable(['ppe_kit_id', 'ppe_item_id', 'ppe_item_variant_id', 'qty', 'sort_order'])]
class PpeKitItem extends Model
{
    use SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['qty' => 'integer', 'sort_order' => 'integer'];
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
