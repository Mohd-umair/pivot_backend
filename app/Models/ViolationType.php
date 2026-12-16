<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WarningLevel;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A kind of HSE violation with its usual warning level. Admin-editable lookup.
 *
 * @property int $id
 * @property string $name
 * @property WarningLevel $default_severity
 * @property bool $is_active
 */
#[Fillable(['name', 'default_severity', 'is_active'])]
class ViolationType extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'default_severity' => 'verbal'];

    protected function casts(): array
    {
        return ['default_severity' => WarningLevel::class, 'is_active' => 'boolean'];
    }

    /** @param Builder<ViolationType> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
}
