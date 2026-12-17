<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Inductions, Certificates and Incidents links were seeded with
 * employees.view, so every user (the medical team too) saw them. They now
 * need hse.view (hse.edit includes it). Only rows still on the seeded key
 * change; a key an admin set by hand is kept.
 *
 * Deploy: run `php artisan permissions:sync` so hse.view exists.
 */
return new class extends Migration
{
    private const array ROUTES = ['/inductions', '/certificates', '/incidents'];

    public function up(): void
    {
        $this->swap('employees.view', 'hse.view');
    }

    public function down(): void
    {
        $this->swap('hse.view', 'employees.view');
    }

    private function swap(string $from, string $to): void
    {
        DB::table('menu_items')
            ->whereIn('route', self::ROUTES)
            ->where('permission_key', $from)
            ->update(['permission_key' => $to]);

        MenuService::clearCache();
    }
};
