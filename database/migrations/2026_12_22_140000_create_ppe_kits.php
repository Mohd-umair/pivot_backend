<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Standard PPE kits: a named list of items (for example "New worker": helmet,
| vest, shoes, coverall, glasses) that fills the Issue PPE form in one click.
| Also adds the "Standard kits" link to the PPE menu section, after PPE reasons.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ppe_kits')) {
            Schema::create('ppe_kits', function (Blueprint $table): void {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->string('name', 100)->index(); // unique among kits not deleted (checked by the request)
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }

        if (! Schema::hasTable('ppe_kit_items')) {
            Schema::create('ppe_kit_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ppe_kit_id')->constrained()->cascadeOnDelete();
                $table->foreignId('ppe_item_id')->constrained()->restrictOnDelete();
                $table->foreignId('ppe_item_variant_id')->nullable()->constrained('ppe_item_variants')->restrictOnDelete();
                $table->unsignedSmallInteger('qty');
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }

        $reasons = DB::table('menu_items')->where('route', '/ppe/reasons')->whereNull('company_id')->first(['parent_id', 'sort_order']);
        if ($reasons !== null && ! DB::table('menu_items')->where('route', '/ppe/kits')->exists()) {
            // Right after PPE reasons: the links below it move down one.
            $sort = (int) $reasons->sort_order + 1;
            DB::table('menu_items')->where('parent_id', $reasons->parent_id)->where('sort_order', '>=', $sort)->increment('sort_order');
            $now = now();
            DB::table('menu_items')->insert([
                'parent_id' => $reasons->parent_id, 'type' => 'link', 'label' => 'Standard kits', 'icon' => 'checklist',
                'route' => '/ppe/kits', 'permission_key' => 'ppe.settings', 'sort_order' => $sort, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            MenuService::clearCache();
        }
    }

    public function down(): void
    {
        $row = DB::table('menu_items')->where('route', '/ppe/kits')->first(['parent_id', 'sort_order']);
        if ($row !== null) {
            DB::table('menu_items')->where('route', '/ppe/kits')->delete();
            DB::table('menu_items')->where('parent_id', $row->parent_id)->where('sort_order', '>', $row->sort_order)->decrement('sort_order');
        }
        MenuService::clearCache();
        Schema::dropIfExists('ppe_kit_items');
        Schema::dropIfExists('ppe_kits');
    }
};
