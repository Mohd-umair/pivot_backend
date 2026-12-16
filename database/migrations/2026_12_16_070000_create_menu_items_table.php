<?php

declare(strict_types=1);

use App\Enums\MenuItemType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sidebar menu, stored as data (GET /api/v1/me/menu builds the tree).
| A self-referencing parent_id gives unlimited nesting: section > group >
| group > link ... Each row may name a catalog permission; NULL = everyone
| signed in. company_id NULL = the shared default menu for every company.
|
| Guarded: the table was first created by hand on some machines, so an
| existing table is left untouched.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('menu_items')) {
            return;
        }

        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->cascadeOnDelete();
            $table->enum('type', MenuItemType::values())->default(MenuItemType::Link->value);
            $table->string('label', 100);
            $table->string('icon', 60)->nullable(); // Material Symbols name, e.g. "dashboard"
            $table->string('route', 200)->nullable(); // Angular route, e.g. "/employees"
            $table->string('external_url', 500)->nullable();
            $table->boolean('open_in_new_tab')->default(false);
            $table->string('permission_key', 60)->nullable(); // catalog key; NULL = everyone signed in
            $table->string('badge_source', 60)->nullable(); // key of a counter the frontend may show
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('company_id')->nullable()->constrained()->restrictOnDelete(); // NULL = all companies
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();

            $table->index(['parent_id', 'sort_order']);
            $table->index(['company_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
