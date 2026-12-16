<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DiseaseCategory;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A chronic or occupational disease (medical lookup). Admin-editable lookup.
 *
 * @property int $id
 * @property string $public_id
 * @property string $name
 * @property DiseaseCategory $category
 * @property bool $is_active
 */
#[Fillable(['name', 'category', 'is_active'])]
class DiseaseType extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['category' => DiseaseCategory::class, 'is_active' => 'boolean'];
    }

    /** @param Builder<DiseaseType> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
}
