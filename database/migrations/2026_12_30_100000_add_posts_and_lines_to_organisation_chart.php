<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * More of the organisation chart:
 * - a box can be a vacant post (no employee, only a title);
 * - two or more people can lead a team together (leads_with_id);
 * - a dashed line to a second person somebody coordinates with (coordinates_with_id);
 * - a section stands in the row above the towers or in the row below them.
 *
 * No new permission: all of it is part of changing the chart (org-chart.chart.edit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_chart_members', function (Blueprint $table): void {
            $table->unsignedBigInteger('employee_id')->nullable()->change(); // null = a vacant post
            $table->string('post_title', 120)->nullable()->after('employee_id'); // only for a vacant post
            // Both point to another row of the same chart.
            $table->foreignId('leads_with_id')->nullable()->after('reports_to_id')->constrained('org_chart_members')->nullOnDelete();
            $table->foreignId('coordinates_with_id')->nullable()->after('leads_with_id')->constrained('org_chart_members')->nullOnDelete();
        });

        Schema::table('org_chart_sections', function (Blueprint $table): void {
            // App\Enums\SectionRow. Not "row": that is a reserved word in MySQL.
            $table->string('chart_row', 10)->default('above')->after('colour');
        });
    }

    public function down(): void
    {
        Schema::table('org_chart_sections', function (Blueprint $table): void {
            $table->dropColumn('chart_row');
        });

        // A vacant post cannot stay without the column that allows it.
        $posts = DB::table('org_chart_members')->whereNull('employee_id')->pluck('id');
        DB::table('org_chart_members')->whereIn('reports_to_id', $posts)->update(['reports_to_id' => null]);
        Schema::table('org_chart_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('coordinates_with_id');
            $table->dropConstrainedForeignId('leads_with_id');
        });
        DB::table('org_chart_members')->whereIn('id', $posts)->delete();
        Schema::table('org_chart_members', function (Blueprint $table): void {
            $table->dropColumn('post_title');
            $table->unsignedBigInteger('employee_id')->nullable(false)->change();
        });
    }
};
