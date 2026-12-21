<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sidebar: PPE > Issue PPE (first in the PPE section), for the PPE role (ppe.issue). */
return new class extends Migration
{
    public function up(): void
    {
        $section = DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->value('id');
        if ($section === null || DB::table('menu_items')->where('route', '/ppe/issue')->exists()) {
            return;
        }

        $now = now();
        DB::table('menu_items')->insert([
            'parent_id' => $section, 'type' => 'link', 'label' => 'Issue PPE', 'icon' => 'assignment_ind',
            'route' => '/ppe/issue', 'permission_key' => 'ppe.issue', 'sort_order' => 5, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', '/ppe/issue')->delete();
        MenuService::clearCache();
    }
};
