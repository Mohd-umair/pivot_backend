<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The chart is made of posts first, people second: every box is a post with a
 * designation from the list of positions, filled by a person or still vacant.
 *
 * - position_id: the designation of the post. post_title stays as an own name for it.
 * - The boxes that are there already become posts: one with a person gets the
 *   designation of that person, a vacant one the designation its title names.
 *
 * No new permission: all of it is part of changing the chart (org-chart.chart.edit).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('org_chart_members', function (Blueprint $table): void {
            $table->foreignId('position_id')->nullable()->after('employee_id')->constrained('positions')->nullOnDelete();
        });

        $designations = DB::table('employees')->whereIn('id', DB::table('org_chart_members')->whereNotNull('employee_id')->select('employee_id'))
            ->whereNotNull('position_id')->pluck('position_id', 'id');
        $titles = DB::table('positions')->whereNull('deleted_at')->pluck('id', 'title')
            ->mapWithKeys(static fn (mixed $id, mixed $title): array => [mb_strtolower(trim((string) $title)) => $id]);

        foreach (DB::table('org_chart_members')->orderBy('id')->get(['id', 'employee_id', 'post_title']) as $box) {
            $position = $box->employee_id === null
                ? $titles->get(mb_strtolower(trim((string) $box->post_title)))
                : $designations->get($box->employee_id);
            if ($position !== null) {
                DB::table('org_chart_members')->where('id', $box->id)->update(['position_id' => $position]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('org_chart_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('position_id');
        });
    }
};
