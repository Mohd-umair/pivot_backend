<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A PPE item that can be issued (helmet, boots, vest...). Admin-editable lookup. */
#[Fillable(['name', 'is_active','validity_days', 'unit', 'sort_order'])]
class PpeItem extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'validity_days' => 'integer', 'sort_order' => 'integer'];
    }

    /** @param Builder<PpeItem> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
        /** @return HasMany<PpeItemVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(PpeItemVariant::class);
    }

    
}
