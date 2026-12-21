<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sidebar: a PPE section (between Tools and Administration) with the
 * PPE items settings page. Later PPE pages are added under the same section.
 * Skipped if an admin already made a PPE section by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->exists()) {
            return;
        }

        $now = now();
        $sectionId = DB::table('menu_items')->insertGetId([
            'type' => 'section', 'label' => 'PPE', 'sort_order' => 35, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('menu_items')->insert([
            'parent_id' => $sectionId, 'type' => 'link', 'label' => 'PPE items', 'icon' => 'inventory_2',
            'route' => '/ppe/settings', 'permission_key' => 'ppe.settings', 'sort_order' => 10, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        MenuService::clearCache();
    }

    public function down(): void
    {
        $section = DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->value('id');
        if ($section !== null) {
            DB::table('menu_items')->where('parent_id', $section)->delete();
            DB::table('menu_items')->where('id', $section)->delete();
        }

        MenuService::clearCache();
    }
};