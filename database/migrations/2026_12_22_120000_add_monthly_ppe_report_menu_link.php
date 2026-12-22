<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sidebar: PPE > Monthly PPE report, right after PPE register, for anyone with ppe.view. */
return new class extends Migration
{
    public function up(): void
    {
        $register = DB::table('menu_items')->where('route', '/ppe/register')->whereNull('company_id')->first(['parent_id', 'sort_order']);
        if ($register === null || DB::table('menu_items')->where('route', '/ppe/monthly')->exists()) {
            return;
        }

        // Make room after PPE register: the links below it move down one.
        $sort = (int) $register->sort_order + 1;
        DB::table('menu_items')->where('parent_id', $register->parent_id)->where('sort_order', '>=', $sort)->increment('sort_order');

        $now = now();
        DB::table('menu_items')->insert([
            'parent_id' => $register->parent_id, 'type' => 'link', 'label' => 'Monthly PPE report', 'icon' => 'calendar_month',
            'route' => '/ppe/monthly', 'permission_key' => 'ppe.view', 'sort_order' => $sort, 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        MenuService::clearCache();
    }

    public function down(): void
    {
        $row = DB::table('menu_items')->where('route', '/ppe/monthly')->first(['parent_id', 'sort_order']);
        if ($row !== null) {
            DB::table('menu_items')->where('route', '/ppe/monthly')->delete();
            DB::table('menu_items')->where('parent_id', $row->parent_id)->where('sort_order', '>', $row->sort_order)->decrement('sort_order');
        }
        MenuService::clearCache();
    }
};
