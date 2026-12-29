<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The organisation chart of a project: its towers, its coloured sections, and
 * who works under whom. The people themselves are the employees; a row here
 * only says where someone stands. Whether they are still on the project, on
 * leave or gone is read from the employee each time (App\Services\OrgChart\OrgChart).
 *
 * Deploy: run `php artisan permissions:sync` for the org-chart permissions.
 */
return new class extends Migration
{
    private const array LINKS = [
        ['label' => 'Organisation chart', 'icon' => 'account_tree', 'route' => '/org-chart', 'permission_key' => 'org-chart.chart.view', 'sort_order' => 10],
        ['label' => 'Chart setup', 'icon' => 'domain', 'route' => '/org-chart/setup', 'permission_key' => 'org-chart.towers.view', 'sort_order' => 20],
    ];

    public function up(): void
    {
        $audit = static function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();
        };

        Schema::create('project_towers', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true); // off = not offered any more
            $audit($table);

            $table->index(['project_id', 'sort_order']);
        });

        Schema::create('org_chart_sections', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->string('colour', 20); // App\Enums\SectionColour
            $table->unsignedSmallInteger('sort_order')->default(0);
            $audit($table);

            $table->index(['project_id', 'sort_order']);
        });

        Schema::create('org_chart_members', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('reports_to_id')->nullable()->constrained('org_chart_members')->nullOnDelete(); // null = top of the chart
            $table->foreignId('tower_id')->nullable()->constrained('project_towers')->nullOnDelete(); // null = the whole project
            $table->foreignId('section_id')->nullable()->constrained('org_chart_sections')->nullOnDelete();
            $table->string('shift', 10)->default('day');
            $table->boolean('is_shared')->default(false); // belongs to another project, but works here too
            $audit($table);

            // One row for each person and chart, also after a removal: it is restored when they come back.
            $table->unique(['project_id', 'employee_id']);
        });

        Schema::table('positions', function (Blueprint $table): void {
            // null = the app decides: staff, foremen and charge hands (App\Services\OrgChart\ChartPeople)
            $table->boolean('show_on_chart')->nullable()->after('is_active');
        });

        // On a new database the first links are not there yet: the seeder adds these too.
        $root = DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->whereNull('deleted_at');
        $last = (clone $root)->whereIn('route', ['/dashboard', '/employees'])->max('sort_order');
        if ($last !== null) {
            $sort = $last + 1;
            (clone $root)->where('sort_order', '>=', $sort)->increment('sort_order');
            $group = DB::table('menu_items')->insertGetId([
                'type' => 'group', 'label' => 'Organisation', 'icon' => 'account_tree', 'sort_order' => $sort,
                'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach (self::LINKS as $link) {
                DB::table('menu_items')->insert([
                    ...$link, 'parent_id' => $group, 'type' => 'link', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        } else {
            // The PPE group is there already, with its old place: the new group comes before it.
            (clone $root)->where('type', 'group')->increment('sort_order', 10);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->whereIn('route', array_column(self::LINKS, 'route'))->delete();
        DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->where('type', 'group')->where('label', 'Organisation')->delete();
        MenuService::clearCache();

        Schema::table('positions', function (Blueprint $table): void {
            $table->dropColumn('show_on_chart');
        });
        Schema::dropIfExists('org_chart_members');
        Schema::dropIfExists('org_chart_sections');
        Schema::dropIfExists('project_towers');
    }
};
