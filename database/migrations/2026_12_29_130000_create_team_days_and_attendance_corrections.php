<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The engineer's check of a foreman's day, and the timekeeper's corrections.
 *
 * manpower_team_days: a foreman's team of one day, once it was sent.
 * manpower_team_day_steps: every send, approval and return, kept for good.
 * attendance_corrections: what the timekeeper settled, with the reason. Times
 * entered by hand are linked from the working day and count before the punches.
 *
 * Deploy: run `php artisan permissions:sync` for manpower.approve and manpower.correct.
 */
return new class extends Migration
{
    private const array LINKS = [
        ['label' => 'Team approvals', 'icon' => 'fact_check', 'route' => '/manpower/approvals', 'permission_key' => 'manpower.approve', 'sort_order' => 7],
        ['label' => 'Attendance issues', 'icon' => 'rule', 'route' => '/manpower/problems', 'permission_key' => 'manpower.correct', 'sort_order' => 8],
    ];

    public function up(): void
    {
        Schema::create('manpower_team_days', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('foreman_id')->constrained('users')->restrictOnDelete();
            $table->date('work_date');
            $table->string('status', 10); // TeamDayStatus
            $table->dateTime('sent_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('note', 500)->nullable(); // why it was sent back
            $this->authors($table);

            $table->unique(['project_id', 'foreman_id', 'work_date']);
            $table->index(['project_id', 'status', 'work_date']);
        });

        Schema::create('manpower_team_day_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_day_id')->constrained('manpower_team_days')->cascadeOnDelete();
            $table->string('step', 10); // TeamDayStatus it moved to
            $table->unsignedSmallInteger('people'); // in the team at that moment
            $table->string('note', 500)->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('created_at');
        });

        Schema::create('attendance_corrections', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('punch_no', 30);
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_worker_id')->nullable()->constrained()->nullOnDelete();
            $table->date('work_date');
            $table->string('kind', 10); // CorrectionKind
            $table->dateTime('in_at')->nullable(); // UTC, only for times
            $table->dateTime('out_at')->nullable();
            $table->string('reason', 500);
            $this->authors($table);

            $table->index(['project_id', 'work_date']);
            $table->index(['punch_no', 'work_date']);
        });

        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->foreignId('attendance_correction_id')->nullable()->after('erp_other_out_at')->constrained()->nullOnDelete();
        });

        $group = DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->whereNull('deleted_at')
            ->where('type', 'group')->where('label', 'Attendance')->value('id');
        // On a new database the menu is still empty: the seeder adds the links.
        foreach ($group === null ? [] : self::LINKS as $link) {
            DB::table('menu_items')->insert([
                ...$link, 'parent_id' => $group, 'type' => 'link', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->whereIn('route', array_column(self::LINKS, 'route'))->delete();
        MenuService::clearCache();
        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('attendance_correction_id');
        });
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('manpower_team_day_steps');
        Schema::dropIfExists('manpower_team_days');
        // Days that existed only by a correction have no punch.
        DB::table('attendance_work_days')->where('punches', 0)->delete();
    }

    private function authors(Blueprint $table): void
    {
        $table->unsignedBigInteger('created_by')->nullable();
        $table->unsignedBigInteger('updated_by')->nullable();
        $table->timestamps();
        $table->softDeletes();
        $table->unsignedBigInteger('deleted_by')->nullable();
    }
};
