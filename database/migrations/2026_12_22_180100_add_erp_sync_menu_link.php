<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sidebar: Admin > ERP sync, right after Audit log, for anyone with erp.sync. */
return new class extends Migration
{
    public function up(): void
    {
        $audit = DB::table('menu_items')->where('route', '/admin/audit')->whereNull('company_id')->first(['parent_id', 'sort_order']);
        if ($audit === null || DB::table('menu_items')->where('route', '/admin/erp-sync')->exists()) {
            return;
        }

        $sort = (int) $audit->sort_order + 1;
        DB::table('menu_items')->where('parent_id', $audit->parent_id)->where('sort_order', '>=', $sort)->increment('sort_order');

        $now = now();
        DB::table('menu_items')->insert([
            'parent_id' => $audit->parent_id, 'type' => 'link', 'label' => 'ERP sync', 'icon' => 'sync',
            'route' => '/admin/erp-sync', 'permission_key' => 'erp.sync', 'sort_order' => $sort, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        MenuService::clearCache();
    }

    public function down(): void
    {
        $row = DB::table('menu_items')->where('route', '/admin/erp-sync')->first(['parent_id', 'sort_order']);
        if ($row !== null) {
            DB::table('menu_items')->where('route', '/admin/erp-sync')->delete();
            DB::table('menu_items')->where('parent_id', $row->parent_id)->where('sort_order', '>', $row->sort_order)->decrement('sort_order');
        }
        MenuService::clearCache();
    }
};
