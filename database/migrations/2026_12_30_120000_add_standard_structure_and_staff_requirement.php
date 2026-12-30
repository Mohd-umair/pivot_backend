<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The chart of a project is made from numbers: how many posts of each designation it needs.
 *
 * - positions.works_under_id: the standard structure of the company. Under which
 *   designation this one normally works; the new posts of a chart are placed by it.
 * - positions.works_under_source: who said so. 'draft' = filled in from the sample
 *   chart and not checked yet, 'manual' = somebody chose or confirmed it, null = nobody yet.
 * - No table for the numbers: the number of a designation is how many posts the
 *   chart has for it (org_chart_members).
 * - The menu link of the new page Staff requirement.
 *
 * New permissions (config/permissions.php, run permissions:sync): org-chart.requirement.view / edit.
 */
return new class extends Migration
{
    private const string ROUTE = '/staff-requirement';

    public function up(): void
    {
        Schema::table('positions', function (Blueprint $table): void {
            $table->foreignId('works_under_id')->nullable()->after('show_on_chart')->constrained('positions')->nullOnDelete();
            $table->string('works_under_source', 10)->nullable()->after('works_under_id');
        });

        // Beside the chart, in the same menu group. On a new database the seeder adds it.
        $chart = DB::table('menu_items')->whereNull('deleted_at')->where('route', '/org-chart')->first();
        if ($chart !== null && ! DB::table('menu_items')->where('route', self::ROUTE)->exists()) {
            DB::table('menu_items')->insert([
                'company_id' => $chart->company_id, 'parent_id' => $chart->parent_id, 'type' => 'link',
                'label' => 'Staff requirement', 'icon' => 'groups', 'route' => self::ROUTE,
                'permission_key' => 'org-chart.requirement.view', 'sort_order' => $chart->sort_order + 5,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', self::ROUTE)->delete();
        MenuService::clearCache();

        Schema::table('positions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('works_under_id');
            $table->dropColumn('works_under_source');
        });
    }
};
