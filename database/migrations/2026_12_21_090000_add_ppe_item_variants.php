<?php

declare(strict_types=1);

use App\Enums\PpeCategory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| PPE items get a validity period and a unit; each item gets variants
| (colour, size, category) that carry the ERP item code.
*/
return new class extends Migration
{
       public function up(): void
    {
        Schema::table('ppe_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('ppe_items', 'validity_days')) {
                $table->unsignedSmallInteger('validity_days')->nullable()->after('name'); // NULL = never expires
            }
            if (! Schema::hasColumn('ppe_items', 'unit')) {
                $table->string('unit', 10)->default('NOS')->after('validity_days');
            }
            if (! Schema::hasColumn('ppe_items', 'sort_order')) {
                $table->unsignedSmallInteger('sort_order')->default(0)->after('unit');
            }
        });

        if (Schema::hasTable('ppe_item_variants')) {
            return;
        }

        Schema::create('ppe_item_variants', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('ppe_item_id')->constrained()->restrictOnDelete();
            $table->string('colour', 30)->nullable();
            $table->string('size', 10)->nullable();
            $table->enum('category', PpeCategory::values())->nullable(); // NULL = anyone
            $table->string('erp_item_code', 20)->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->index(['ppe_item_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ppe_item_variants');
        Schema::table('ppe_items', function (Blueprint $table): void {
            $table->dropColumn(['validity_days', 'unit', 'sort_order']);
        });
    }
};