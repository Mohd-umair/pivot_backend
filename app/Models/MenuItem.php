<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MenuItemType;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\TracksAuthor;
use App\Services\Menu\MenuService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One row of the sidebar menu. Rows form a tree through parent_id, so a menu
 * can have sub menus and sub-sub menus without limit. See MenuService.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property MenuItemType $type
 * @property string $label
 * @property string|null $icon
 * @property string|null $route
 * @property string|null $external_url
 * @property bool $open_in_new_tab
 * @property string|null $permission_key
 * @property string|null $badge_source
 * @property int $sort_order
 * @property bool $is_active
 * @property int|null $company_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property int|null $deleted_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
final class MenuItem extends Model
{
    use AuditsChanges, SoftDeletes, TracksAuthor;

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

    /** @var array<string, mixed> */
    protected $attributes = [
        'type' => 'link',
        'open_in_new_tab' => false,
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'type' => MenuItemType::class,
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'open_in_new_tab' => 'boolean',
            'company_id' => 'integer',
        ];
    }

    // Parent item (sub menu ka upar wala)
    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    // Seedhe children, order ke saath
    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    // Kis ne banaya / badla / delete kiya
    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<User, $this> */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    // Sirf active items: MenuItem::active()->get()
    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    // Shared menu (company_id NULL) + is company ke apne items
    /** @param Builder<self> $query */
    public function scopeVisibleToCompany(Builder $query, ?int $companyId): void
    {
        $query->where(function (Builder $q) use ($companyId): void {
            $q->whereNull('company_id');
            if ($companyId !== null) {
                $q->orWhere('company_id', $companyId);
            }
        });
    }

    // Audit log mein "settings" ke neeche (Admin > Audit log)
    protected function auditLogName(): string
    {
        return 'settings';
    }

    // Menu badle to menu ka cache purana ho jaye
    protected static function booted(): void
    {
        self::saved(fn () => MenuService::clearCache());
        self::deleted(fn () => MenuService::clearCache());
        self::restored(fn () => MenuService::clearCache());
    }
}
