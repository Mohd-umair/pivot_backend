<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A work area (the screens' word for a project zone: the place on site where a
 * foreman's team works) can say which package and which tower it is part of.
 * Both stay empty for an area of the whole project, and for every existing row.
 * With them the Daily Manpower Report adds up the labour of each package.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_zones', function (Blueprint $table): void {
            $table->foreignId('package_id')->nullable()->after('project_id')->constrained('project_packages')->nullOnDelete();
            $table->foreignId('tower_id')->nullable()->after('package_id')->constrained('project_towers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_zones', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tower_id');
            $table->dropConstrainedForeignId('package_id');
        });
    }
};
