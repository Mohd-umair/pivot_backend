<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| PPE the central store sends to a project (an allotment), item by item.
| A project's stock = allotted - given to its workers. Also adds the
| "Project stock" link to the PPE menu section.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ppe_allotments')) {
            Schema::create('ppe_allotments', function (Blueprint $table): void {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->foreignId('project_id')->constrained()->restrictOnDelete();
                $table->date('allotted_on');
                $table->string('reference', 50)->nullable(); // delivery note / MR number
                $table->string('remarks', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();

                $table->index(['project_id', 'allotted_on']);
            });
        }

        if (! Schema::hasTable('ppe_allotment_items')) {
            Schema::create('ppe_allotment_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('ppe_allotment_id')->constrained()->cascadeOnDelete();
                $table->foreignId('ppe_item_id')->constrained()->restrictOnDelete();
                $table->foreignId('ppe_item_variant_id')->nullable()->constrained('ppe_item_variants')->restrictOnDelete();
                $table->unsignedInteger('qty');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }

        $section = DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->value('id');
        if ($section !== null && ! DB::table('menu_items')->where('route', '/ppe/allotments')->exists()) {
            $now = now();
            DB::table('menu_items')->insert([
                'parent_id' => $section, 'type' => 'link', 'label' => 'Project stock', 'icon' => 'local_shipping',
                'route' => '/ppe/allotments', 'permission_key' => 'ppe.view', 'sort_order' => 8, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            MenuService::clearCache();
        }
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', '/ppe/allotments')->delete();
        MenuService::clearCache();
        Schema::dropIfExists('ppe_allotment_items');
        Schema::dropIfExists('ppe_allotments');
    }
};
