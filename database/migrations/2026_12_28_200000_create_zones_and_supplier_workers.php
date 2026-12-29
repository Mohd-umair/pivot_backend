<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * For the manpower records: the zones of a project, and the workers of labour
 * suppliers. A supplier worker is known by the punch number, so the attendance
 * rows of that number point to the worker.
 *
 * Labour suppliers are not the subcontractors of the PPE pages: the site
 * reports count supplied and subcontractor workers apart.
 *
 * Deploy: run `php artisan permissions:sync` for manpower.manage.
 */
return new class extends Migration
{
    private const array LINKS = [
        ['label' => 'Supplier workers', 'icon' => 'group_add', 'route' => '/manpower/supplier-workers', 'sort_order' => 4],
        ['label' => 'Project zones', 'icon' => 'grid_view', 'route' => '/manpower/zones', 'sort_order' => 5],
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

        Schema::create('project_zones', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->boolean('is_active')->default(true); // off = not offered any more
            $audit($table);

            $table->index(['project_id', 'name']);
        });

        Schema::create('labour_suppliers', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 150);
            $audit($table);

            $table->unique(['company_id', 'name']);
        });

        Schema::create('supplier_workers', function (Blueprint $table) use ($audit): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('labour_supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete(); // where they work now
            $table->string('punch_no', 30); // BioTime emp_code, in capitals
            $table->string('name', 150);
            $table->string('trade', 100)->nullable();
            $table->boolean('is_active')->default(true); // off = left
            $audit($table);

            $table->index(['company_id', 'punch_no']);
            $table->index(['project_id', 'is_active']);
        });

        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->foreignId('supplier_worker_id')->nullable()->after('employee_id')->constrained()->nullOnDelete();
        });

        $group = DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->whereNull('deleted_at')
            ->where('type', 'group')->where('label', 'Attendance')->value('id');
        // On a new database the menu is still empty: the seeder adds the links.
        if ($group !== null) {
            foreach (self::LINKS as $link) {
                DB::table('menu_items')->insert([
                    ...$link, 'parent_id' => $group, 'type' => 'link', 'permission_key' => 'manpower.manage',
                    'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->whereIn('route', array_column(self::LINKS, 'route'))->delete();
        MenuService::clearCache();

        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('supplier_worker_id');
        });
        Schema::dropIfExists('supplier_workers');
        Schema::dropIfExists('labour_suppliers');
        Schema::dropIfExists('project_zones');
    }
};
