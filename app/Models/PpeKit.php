<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A standard PPE kit: a named list of items (and colour / size, quantity)
 * that fills the Issue PPE form in one click. Admin-editable (ppe.settings).
 *
 * @property string $name
 * @property int $sort_order
 * @property bool $is_active
 */
#[Fillable(['name', 'sort_order', 'is_active'])]
class PpeKit extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return HasMany<PpeKitItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PpeKitItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /** @param Builder<PpeKit> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
}
