<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The left menu gets a group Projects, for everything that is set per project:
 *
 * - Projects (the list, was Admin > Projects; the page moves from /admin/projects to /projects),
 * - Staff requirement (was under Organisation),
 * - Towers & sections (the per-project half of Chart setup; /chart-setup becomes /towers).
 *
 * Organisation keeps what is the same for all projects: the chart, and the new
 * page Standard structure (/standard-structure, the other half of Chart setup).
 *
 * Only menu rows change. No permission changes: every link keeps the key it had,
 * and the new link uses org-chart.designations.view, which showed that part before.
 * Links an admin deleted are not made again; hidden ones stay hidden.
 * On a new database the seeder builds this menu, and this migration finds nothing to do.
 */
return new class extends Migration
{
    private const string STRUCTURE = '/standard-structure';

    public function up(): void
    {
        $chart = $this->link('/org-chart');
        $organisation = $chart === null || $chart->parent_id === null ? null : DB::table('menu_items')->where('id', $chart->parent_id)->first();
        if ($chart === null || $organisation === null) {
            return;
        }

        $group = DB::table('menu_items')->whereNull('deleted_at')->where('type', 'group')->where('label', 'Projects')
            ->where('parent_id', $organisation->parent_id)->value('id');
        $group ??= DB::table('menu_items')->insertGetId([
            'company_id' => $organisation->company_id, 'parent_id' => $organisation->parent_id, 'type' => 'group',
            'label' => 'Projects', 'icon' => 'apartment', 'sort_order' => max(0, $organisation->sort_order - 5),
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $moves = [
            '/admin/projects' => ['route' => '/projects', 'sort_order' => 10],
            '/staff-requirement' => ['sort_order' => 20],
            '/chart-setup' => ['route' => '/towers', 'label' => 'Towers & sections', 'sort_order' => 30],
        ];
        foreach ($moves as $route => $change) {
            DB::table('menu_items')->whereNull('deleted_at')->where('route', $route)
                ->update([...$change, 'parent_id' => $group, 'updated_at' => now()]);
        }

        if (! DB::table('menu_items')->where('route', self::STRUCTURE)->exists()) {
            DB::table('menu_items')->insert([
                'company_id' => $chart->company_id, 'parent_id' => $chart->parent_id, 'type' => 'link',
                'label' => 'Standard structure', 'icon' => 'schema', 'route' => self::STRUCTURE,
                'permission_key' => 'org-chart.designations.view', 'sort_order' => $chart->sort_order + 10,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        $chart = $this->link('/org-chart');
        $projects = $this->link('/projects');
        $admin = $this->link('/admin/users');
        DB::table('menu_items')->where('route', self::STRUCTURE)->delete();

        if ($projects !== null && $admin !== null) {
            DB::table('menu_items')->where('id', $projects->id)
                ->update(['route' => '/admin/projects', 'parent_id' => $admin->parent_id, 'sort_order' => $admin->sort_order + 20, 'updated_at' => now()]);
        }
        if ($chart !== null) {
            DB::table('menu_items')->whereNull('deleted_at')->where('route', '/staff-requirement')
                ->update(['parent_id' => $chart->parent_id, 'sort_order' => $chart->sort_order + 5, 'updated_at' => now()]);
            DB::table('menu_items')->whereNull('deleted_at')->where('route', '/towers')
                ->update(['route' => '/chart-setup', 'label' => 'Chart setup', 'parent_id' => $chart->parent_id, 'sort_order' => $chart->sort_order + 10, 'updated_at' => now()]);
        }
        // The group goes only when nothing is left in it.
        if ($projects !== null && ! DB::table('menu_items')->where('parent_id', $projects->parent_id)->exists()) {
            DB::table('menu_items')->where('id', $projects->parent_id)->where('type', 'group')->where('label', 'Projects')->delete();
        }
        MenuService::clearCache();
    }

    private function link(string $route): ?stdClass
    {
        return DB::table('menu_items')->whereNull('deleted_at')->where('route', $route)->first();
    }
};
