<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Monthly timesheets of labour suppliers, the differences someone settled, and
 * the months a site confirmed.
 *
 * Deploy: run `php artisan permissions:sync` for manpower.month.
 */
return new class extends Migration
{
    private const array LINKS = [
        ['label' => 'Timesheets', 'icon' => 'compare_arrows', 'route' => '/manpower/timesheets', 'permission_key' => 'manpower.view', 'sort_order' => 10],
        ['label' => 'Monthly record', 'icon' => 'calendar_month', 'route' => '/manpower/month', 'permission_key' => 'manpower.view', 'sort_order' => 11],
    ];

    public function up(): void
    {
        // A new upload for the same supplier and month replaces the old one, which stays as deleted.
        Schema::create('manpower_supplier_timesheets', function (Blueprint $table): void {
            $this->start($table);
            $table->foreignId('labour_supplier_id')->constrained()->restrictOnDelete();
            $table->char('month', 7); // 2026-12
            $table->string('file_name');
            $table->json('workers'); // punch_no, name, days (day of the month => minutes)
            $this->authors($table);

            $table->index(['project_id', 'month', 'labour_supplier_id'], 'manpower_supplier_timesheets_month_index');
        });

        Schema::create('manpower_timesheet_settlements', function (Blueprint $table): void {
            $this->start($table);
            $table->foreignId('labour_supplier_id')->constrained()->restrictOnDelete();
            $table->char('month', 7);
            $table->string('punch_no', 30);
            $table->json('differences'); // as they were; other ones are open again
            $table->string('reason', 500);
            $this->authors($table);

            $table->index(['project_id', 'month', 'labour_supplier_id'], 'manpower_timesheet_settlements_month_index');
        });

        Schema::create('manpower_months', function (Blueprint $table): void {
            $this->start($table);
            $table->char('month', 7);
            $table->longText('record'); // JSON: the month as it was confirmed
            $table->string('note', 500)->nullable();
            $table->timestamp('reopened_at')->nullable(); // null = the month is closed
            $table->unsignedBigInteger('reopened_by')->nullable();
            $table->string('reopen_reason', 500)->nullable();
            $this->authors($table);

            $table->index(['project_id', 'month']);
        });

        $group = DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->whereNull('deleted_at')
            ->where('type', 'group')->where('label', 'Attendance')->value('id');
        // On a new database the menu is still empty: the seeder adds the links.
        if ($group !== null) {
            foreach (self::LINKS as $link) {
                DB::table('menu_items')->insert([
                    ...$link, 'parent_id' => $group, 'type' => 'link', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->whereIn('route', array_column(self::LINKS, 'route'))->delete();
        MenuService::clearCache();
        Schema::dropIfExists('manpower_months');
        Schema::dropIfExists('manpower_timesheet_settlements');
        Schema::dropIfExists('manpower_supplier_timesheets');
    }

    private function start(Blueprint $table): void
    {
        $table->id();
        $table->ulid('public_id')->unique();
        $table->foreignId('project_id')->constrained()->restrictOnDelete();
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
