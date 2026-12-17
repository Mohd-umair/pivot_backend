<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The QR & Stickers page now lives at /qr-stickers. Menu links still on the
 * old seeded paths (/helmet-tags, which never had a page, and /qr) move
 * there; a link an admin pointed elsewhere is kept.
 */
return new class extends Migration
{
    private const array OLD = ['/helmet-tags', '/qr'];

    private const string NEW = '/qr-stickers';

    public function up(): void
    {
        DB::table('menu_items')->whereIn('route', self::OLD)->update(['route' => self::NEW]);

        MenuService::clearCache();
    }

    public function down(): void
    {
        // Both old paths ended on the same page; going back cannot tell them apart. The page keeps a /qr redirect.
        DB::table('menu_items')->where('route', self::NEW)->update(['route' => '/qr']);

        MenuService::clearCache();
    }
};
