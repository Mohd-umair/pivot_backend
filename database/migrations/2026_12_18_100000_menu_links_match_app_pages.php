<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The seeded Import and Audit log links pointed at paths the app has no page
 * for (/imports, /admin/audit-log), so clicking them showed "Page not found".
 * They move to the real pages (/import, /admin/audit); a link an admin
 * pointed elsewhere is kept.
 */
return new class extends Migration
{
    private const array MOVES = [
        '/imports' => '/import',
        '/admin/audit-log' => '/admin/audit',
    ];

    public function up(): void
    {
        foreach (self::MOVES as $old => $new) {
            DB::table('menu_items')->where('route', $old)->update(['route' => $new]);
        }

        MenuService::clearCache();
    }

    public function down(): void
    {
        foreach (self::MOVES as $old => $new) {
            DB::table('menu_items')->where('route', $new)->update(['route' => $old]);
        }

        MenuService::clearCache();
    }
};
