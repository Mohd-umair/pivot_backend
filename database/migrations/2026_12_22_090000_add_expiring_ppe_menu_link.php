<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sidebar: PPE > Expiring PPE, right after Issue PPE, for anyone with ppe.view. */
return new class extends Migration
{
    public function up(): void
    {
        $section = DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->value('id');
        if ($section === null || DB::table('menu_items')->where('route', '/ppe/expiring')->exists()) {
            return;
        }

        // Make room after Issue PPE (sort 5): the links below it move down one.
        DB::table('menu_items')->where('parent_id', $section)->where('sort_order', '>=', 6)->increment('sort_order');

        $now = now();
        DB::table('menu_items')->insert([
            'parent_id' => $section, 'type' => 'link', 'label' => 'Expiring PPE', 'icon' => 'event_busy',
            'route' => '/ppe/expiring', 'permission_key' => 'ppe.view', 'sort_order' => 6, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        MenuService::clearCache();
    }

    public function down(): void
    {
        $row = DB::table('menu_items')->where('route', '/ppe/expiring')->first(['parent_id', 'sort_order']);
        if ($row !== null) {
            DB::table('menu_items')->where('route', '/ppe/expiring')->delete();
            DB::table('menu_items')->where('parent_id', $row->parent_id)->where('sort_order', '>', $row->sort_order)->decrement('sort_order');
        }
        MenuService::clearCache();
    }
};
