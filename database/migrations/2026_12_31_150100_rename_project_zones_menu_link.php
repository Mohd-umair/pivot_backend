<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Project zones are called Work areas on every screen (the word the management's
 * plan uses: projects, packages, towers and work areas), and the menu link is
 * renamed. A link an admin gave another name keeps that name. Only the label of
 * one menu row changes: no table, route or permission is renamed.
 */
return new class extends Migration
{
    private const string OLD = 'Project zones';

    private const string NEW = 'Work areas';

    public function up(): void
    {
        $this->rename(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->rename(self::NEW, self::OLD);
    }

    private function rename(string $from, string $to): void
    {
        DB::table('menu_items')->where('route', '/manpower/zones')->where('label', $from)->update(['label' => $to, 'updated_at' => now()]);
        MenuService::clearCache();
    }
};
