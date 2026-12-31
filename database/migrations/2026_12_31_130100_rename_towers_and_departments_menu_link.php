<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The page Towers & departments now holds the packages of a project too, so it
 * is called Project setup (the name the management's plan gives this part), and
 * its menu link is renamed. A link an admin gave another name keeps that name.
 * Only the label of one menu row changes: no table, route or permission is renamed.
 */
return new class extends Migration
{
    private const string OLD = 'Towers & departments';

    private const string NEW = 'Project setup';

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
        DB::table('menu_items')->where('route', '/towers')->where('label', $from)->update(['label' => $to, 'updated_at' => now()]);
        MenuService::clearCache();
    }
};
