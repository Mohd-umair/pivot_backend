<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CustomFieldType;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An extra field HSE / HR add from the Admin UI without a developer.
 * visible_to_permission ties the field to a catalog permission (field-level control).
 */
#[Fillable(['company_id', 'module', 'key', 'label', 'type', 'options', 'required', 'visible_to_permission', 'sort_order', 'is_active'])]
class CustomField extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['required' => false, 'sort_order' => 0, 'is_active' => true, 'options' => null, 'visible_to_permission' => null];

    protected function casts(): array
    {
        return [
            'type' => CustomFieldType::class,
            'options' => 'array',
            'required' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<CustomFieldValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(CustomFieldValue::class);
    }

    protected function auditLogName(): string
    {
        return 'settings';
    }
}
