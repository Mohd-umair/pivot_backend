<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sidebar: "Daily attendance", first in the Attendance group. */
return new class extends Migration
{
    private const string ROUTE = '/attendance/daily';

    public function up(): void
    {
        $group = DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->whereNull('deleted_at')
            ->where('type', 'group')->where('label', 'Attendance')->value('id');

        // On a new database the menu is still empty: the seeder adds the link.
        if ($group !== null && ! DB::table('menu_items')->where('route', self::ROUTE)->exists()) {
            DB::table('menu_items')->insert([
                'parent_id' => $group, 'type' => 'link', 'label' => 'Daily attendance', 'icon' => 'event_available',
                'route' => self::ROUTE, 'permission_key' => 'manpower.view', 'sort_order' => 1, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', self::ROUTE)->delete();
        MenuService::clearCache();
    }
};
