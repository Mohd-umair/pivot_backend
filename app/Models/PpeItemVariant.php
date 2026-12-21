<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PpeCategory;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One issuable form of a PPE item: colour, size and who it is for, with its ERP item code.
 *
 * @property int $id
 * @property int $ppe_item_id
 * @property string|null $colour
 * @property string|null $size
 * @property PpeCategory|null $category
 * @property string|null $erp_item_code
 * @property bool $is_active
 * @property-read PpeItem $item
 */
#[Fillable(['ppe_item_id', 'colour', 'size', 'category', 'erp_item_code', 'is_active'])]
class PpeItemVariant extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'category' => PpeCategory::class];
    }

    /** @return BelongsTo<PpeItem, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(PpeItem::class, 'ppe_item_id')->withTrashed();
    }

    /** "Yellow", "Labour, 42", "XL"... for lists and the register. */
    public function label(): string
    {
        return implode(', ', array_filter([$this->colour, $this->category?->name, $this->size])) ?: 'Standard';
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
}