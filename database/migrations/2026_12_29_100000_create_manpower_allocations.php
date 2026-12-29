<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which foreman a worker is with on a day, in which zone and category. One row
 * per person per day, so nobody can be with two foremen on the same day.
 *
 * Deploy: run `php artisan permissions:sync` for manpower.team.
 */
return new class extends Migration
{
    private const string ROUTE = '/manpower/team';

    public function up(): void
    {
        Schema::create('manpower_allocations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('punch_no', 30); // who, as in attendance_work_days
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_worker_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->foreignId('foreman_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_zone_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category', 20);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();

            $table->unique(['company_id', 'punch_no', 'work_date']);
            $table->index(['foreman_id', 'work_date']);
            $table->index(['project_id', 'work_date']);
        });

        $group = DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->whereNull('deleted_at')
            ->where('type', 'group')->where('label', 'Attendance')->value('id');
        // On a new database the menu is still empty: the seeder adds the link.
        if ($group !== null) {
            DB::table('menu_items')->insert([
                'parent_id' => $group, 'type' => 'link', 'label' => 'My team', 'icon' => 'groups', 'route' => self::ROUTE,
                'permission_key' => 'manpower.team', 'sort_order' => 6, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', self::ROUTE)->delete();
        MenuService::clearCache();
        Schema::dropIfExists('manpower_allocations');
    }
};
