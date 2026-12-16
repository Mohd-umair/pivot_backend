<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasUserStamps;
use App\Services\Menu\MenuService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

final class MenuItem extends Model
{
    use SoftDeletes, HasUserStamps;

    protected $table = 'menu_items';

    protected $fillable = [
        'parent_id',
        'type',
        'label',
        'icon',
        'route',
        'external_url',
        'open_in_new_tab',
        'permission_key',
        'badge_source',
        'sort_order',
        'is_active',
        'company_id',
    ];

    protected function casts(): array
    {
        return [
            'parent_id'       => 'integer',
            'sort_order'      => 'integer',
            'is_active'       => 'boolean',
            'open_in_new_tab' => 'boolean',
        ];
    }

    // Parent item (sub menu ka upar wala)
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    // Seedhe children, order ke saath
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    // Kis ne banaya / badla / delete kiya
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    // Sirf active items: MenuItem::active()->get()
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    // Menu badle to menu ka cache purana ho jaye
    protected static function booted(): void
    {
        static::saved(fn () => MenuService::clearCache());
        static::deleted(fn () => MenuService::clearCache());
        static::restored(fn () => MenuService::clearCache());
    }
}