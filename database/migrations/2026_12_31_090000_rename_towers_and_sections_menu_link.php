<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Section" said too little: people added designations as sections. The coloured blocks of a
 * project's chart are now called departments everywhere, so the menu link Towers & sections
 * becomes Towers & departments. A link an admin gave another name keeps that name.
 * Only the label of one menu row changes: no table, route or permission is renamed.
 */
return new class extends Migration
{
    private const string OLD = 'Towers & sections';

    private const string NEW = 'Towers & departments';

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
