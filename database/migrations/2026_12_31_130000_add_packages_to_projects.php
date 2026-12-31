<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Packages of a project: a part of the project that one team builds, with one
 * tower or several buildings in it (project > package > tower). A project needs
 * none: a tower without a package and a post without one stay as they were.
 *
 * A post in a tower is in the package of that tower; a post without a tower can
 * be given a package directly (App\Services\OrgChart\ProjectPackages keeps the
 * two in step).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_packages', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true); // off = not offered any more
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();

            $table->index(['project_id', 'sort_order']);
        });

        Schema::table('project_towers', function (Blueprint $table): void {
            $table->foreignId('package_id')->nullable()->after('project_id')->constrained('project_packages')->nullOnDelete();
        });

        Schema::table('org_chart_members', function (Blueprint $table): void {
            $table->foreignId('package_id')->nullable()->after('reports_to_id')->constrained('project_packages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('org_chart_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('package_id');
        });
        Schema::table('project_towers', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('package_id');
        });
        Schema::dropIfExists('project_packages');
    }
};
