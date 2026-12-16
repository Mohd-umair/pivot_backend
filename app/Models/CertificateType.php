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
 * A third-party certificate type. validity_months NULL = no expiry; expiry of new certificates is derived from it. Admin-editable lookup.
 *
 * @property int $id
 * @property string $name
 * @property int|null $validity_months
 * @property bool $is_active
 */
#[Fillable(['name', 'validity_months', 'issuing_body_required', 'is_active'])]
class CertificateType extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true, 'issuing_body_required' => false, 'validity_months' => null];

    protected function casts(): array
    {
        return ['validity_months' => 'integer', 'issuing_body_required' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @param Builder<CertificateType> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
}
