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

/**
 * Why PPE is given (first issue, damaged, missing...). When `deducts` is on,
 * the worker pays: `deduction_amount` is the usual amount, or NULL when the
 * amount is typed each time the PPE is given. Admin-editable lookup.
 *
 * @property string $name
 * @property bool $deducts
 * @property string|null $deduction_amount
 */
#[Fillable(['name', 'deducts', 'deduction_amount', 'sort_order', 'is_active'])]
class PpeReason extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'deducts' => false];

    protected function casts(): array
    {
        return [
            'deducts' => 'boolean',
            'deduction_amount' => 'decimal:2',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @param Builder<PpeReason> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
}
