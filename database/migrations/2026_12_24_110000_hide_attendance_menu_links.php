<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sidebar: hide the punch-based pages for now; a worker's project comes from
 * the ERP. The Attendance group disappears because nothing is left in it.
 * Pages, permissions and data stay. To show a link again: Admin > Settings >
 * Menu, open the item, switch on "Show in the sidebar" and save.
 */
return new class extends Migration
{
    private const array ROUTES = ['/attendance/other-site', '/attendance/transfers', '/admin/punch-devices'];

    public function up(): void
    {
        $this->show(false);
    }

    public function down(): void
    {
        $this->show(true);
    }

    private function show(bool $active): void
    {
        DB::table('menu_items')->whereIn('route', self::ROUTES)->update(['is_active' => $active, 'updated_at' => now()]);
        MenuService::clearCache();
    }
};
