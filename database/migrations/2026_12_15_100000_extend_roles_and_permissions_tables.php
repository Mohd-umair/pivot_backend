<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Adds the columns the Admin UI needs on top of spatie/laravel-permission's
| tables. Roles are data: name, description, colour, active flag. Only the
| Super Admin role is is_system (cannot be deleted or locked out).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->ulid('public_id')->nullable()->unique()->after('id');
            $table->foreignId('company_id')->nullable()->after('public_id')->constrained()->restrictOnDelete();
            $table->string('description', 500)->nullable()->after('guard_name');
            $table->string('colour', 7)->default('#0B2A4A')->after('description');
            $table->boolean('is_system')->default(false)->after('colour');
            $table->boolean('is_active')->default(true)->after('is_system');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->string('module', 50)->default('general')->after('guard_name')->index();
            $table->string('label')->nullable()->after('module');
            $table->string('description', 500)->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('permissions', function (Blueprint $table): void {
            $table->dropIndex(['module']);
            $table->dropColumn(['module', 'label', 'description']);
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('company_id');
            $table->dropUnique(['public_id']);
            $table->dropColumn(['public_id', 'description', 'colour', 'is_system', 'is_active', 'created_by', 'updated_by']);
        });
    }
};
