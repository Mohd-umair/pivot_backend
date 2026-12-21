<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sidebar: PPE > PPE register (after Issue PPE), for anyone with ppe.view. */
return new class extends Migration
{
    public function up(): void
    {
        $section = DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->value('id');
        if ($section === null || DB::table('menu_items')->where('route', '/ppe/register')->exists()) {
            return;
        }

        $now = now();
        DB::table('menu_items')->insert([
            'parent_id' => $section, 'type' => 'link', 'label' => 'PPE register', 'icon' => 'menu_book',
            'route' => '/ppe/register', 'permission_key' => 'ppe.view', 'sort_order' => 7, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', '/ppe/register')->delete();
        MenuService::clearCache();
    }
};
