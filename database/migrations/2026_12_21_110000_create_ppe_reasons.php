<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| Why PPE is given (first issue, damaged, missing...) and whether the worker
| pays for it. Seeds the site register's reasons and adds the PPE reasons
| page to the PPE menu section.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ppe_reasons')) {
            Schema::create('ppe_reasons', function (Blueprint $table): void {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->string('name', 100)->unique();
                $table->boolean('deducts')->default(false);
                $table->decimal('deduction_amount', 8, 2)->nullable(); // NULL = typed when giving the PPE
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }

        $now = now();
        /** @var list<array{name: string, deducts: bool}> $reasons */
        $reasons = require database_path('seeders/data/ppe_reasons.php');
        foreach ($reasons as $i => $reason) {
            if (DB::table('ppe_reasons')->where('name', $reason['name'])->exists()) {
                continue;
            }
            DB::table('ppe_reasons')->insert([
                'public_id' => (string) Str::ulid(), 'name' => $reason['name'], 'deducts' => $reason['deducts'],
                'sort_order' => ($i + 1) * 10, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        $section = DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->value('id');
        if ($section !== null && ! DB::table('menu_items')->where('route', '/ppe/reasons')->exists()) {
            DB::table('menu_items')->insert([
                'parent_id' => $section, 'type' => 'link', 'label' => 'PPE reasons', 'icon' => 'rule',
                'route' => '/ppe/reasons', 'permission_key' => 'ppe.settings', 'sort_order' => 20, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            MenuService::clearCache();
        }
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', '/ppe/reasons')->delete();
        MenuService::clearCache();
        Schema::dropIfExists('ppe_reasons');
    }
};
