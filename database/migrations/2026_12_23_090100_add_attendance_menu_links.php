<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sidebar: "At another site" after Employees, and Admin > Punch devices after ERP sync. */
return new class extends Migration
{
    /** @var list<array{after: string, label: string, icon: string, route: string, permission: string}> */
    private const array LINKS = [
        ['after' => '/employees', 'label' => 'At another site', 'icon' => 'wrong_location', 'route' => '/attendance/other-site', 'permission' => 'attendance.view'],
        ['after' => '/admin/erp-sync', 'label' => 'Punch devices', 'icon' => 'fingerprint', 'route' => '/admin/punch-devices', 'permission' => 'attendance.devices'],
    ];

    public function up(): void
    {
        foreach (self::LINKS as $link) {
            $before = DB::table('menu_items')->where('route', $link['after'])->whereNull('company_id')->whereNull('deleted_at')->first(['parent_id', 'sort_order']);
            if ($before === null || DB::table('menu_items')->where('route', $link['route'])->exists()) {
                continue;
            }

            $sort = (int) $before->sort_order + 1;
            DB::table('menu_items')->where('parent_id', $before->parent_id)->where('sort_order', '>=', $sort)->increment('sort_order');

            $now = now();
            DB::table('menu_items')->insert([
                'parent_id' => $before->parent_id, 'type' => 'link', 'label' => $link['label'], 'icon' => $link['icon'],
                'route' => $link['route'], 'permission_key' => $link['permission'], 'sort_order' => $sort, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->whereIn('route', array_column(self::LINKS, 'route'))->delete();
        MenuService::clearCache();
    }
};
