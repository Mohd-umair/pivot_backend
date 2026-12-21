<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| PPE for subcontractor workers, who are not in the employee list: the issue
| names the subcontractor company and the worker (name, ID / tally no), and
| has no employee. It counts in the project's stock and in the register, but
| has no expiry alerts. Adds the "Subcontractor PPE" menu link.
*/
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subcontractors')) {
            Schema::create('subcontractors', function (Blueprint $table): void {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->string('name', 150)->unique();
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
                $table->unsignedBigInteger('deleted_by')->nullable();
            });
        }

        Schema::table('ppe_issues', function (Blueprint $table): void {
            $table->unsignedBigInteger('employee_id')->nullable()->change();
        });

        Schema::table('ppe_issues', function (Blueprint $table): void {
            if (! Schema::hasColumn('ppe_issues', 'subcontractor_id')) {
                $table->foreignId('subcontractor_id')->nullable()->after('employee_id')->constrained()->restrictOnDelete();
            }
            if (! Schema::hasColumn('ppe_issues', 'worker_name')) {
                $table->string('worker_name', 150)->nullable()->after('subcontractor_id');
            }
            if (! Schema::hasColumn('ppe_issues', 'worker_id_no')) {
                $table->string('worker_id_no', 50)->nullable()->after('worker_name');
            }
        });

        $section = DB::table('menu_items')->whereNull('parent_id')->where('label', 'PPE')->whereNull('company_id')->value('id');
        if ($section !== null && ! DB::table('menu_items')->where('route', '/ppe/subcontractors')->exists()) {
            $now = now();
            DB::table('menu_items')->insert([
                'parent_id' => $section, 'type' => 'link', 'label' => 'Subcontractor PPE', 'icon' => 'engineering',
                'route' => '/ppe/subcontractors', 'permission_key' => 'ppe.view', 'sort_order' => 6, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            MenuService::clearCache();
        }
    }

    public function down(): void
    {
        DB::table('menu_items')->where('route', '/ppe/subcontractors')->delete();
        MenuService::clearCache();

        // Subcontractor issues have no employee: remove them before the columns go.
        DB::table('ppe_issues')->whereNull('employee_id')->delete();
        Schema::table('ppe_issues', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subcontractor_id');
            $table->dropColumn(['worker_name', 'worker_id_no']);
        });
        Schema::table('ppe_issues', function (Blueprint $table): void {
            $table->unsignedBigInteger('employee_id')->nullable(false)->change();
        });
        Schema::dropIfExists('subcontractors');
    }
};
