<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who confirmed the absent list of a project and day, with the list as it was
 * at that moment. Confirming again adds a row; the older ones stay.
 *
 * Deploy: run `php artisan permissions:sync` for manpower.absent.
 */
return new class extends Migration
{
    private const array LINK = ['label' => 'Manpower report', 'icon' => 'summarize', 'route' => '/manpower/report', 'permission_key' => 'manpower.view', 'sort_order' => 9];

    public function up(): void
    {
        Schema::create('manpower_absent_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->json('people'); // punch_no, name, trade, supplier
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('deleted_by')->nullable();

            $table->index(['project_id', 'work_date']);
        });

        $group = DB::table('menu_items')->whereNull('company_id')->whereNull('parent_id')->whereNull('deleted_at')
            ->where('type', 'group')->where('label', 'Attendance')->value('id');
        // On a new database the menu is still empty: the seeder adds the link.
        if ($group !== null) {
            DB::table('menu_items')->insert([
                ...self::LINK, 'parent_id' => $group, 'type' => 'link', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        MenuService::clearCache();
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', self::LINK['route'])->delete();
        MenuService::clearCache();
        Schema::dropIfExists('manpower_absent_confirmations');
    }
};
