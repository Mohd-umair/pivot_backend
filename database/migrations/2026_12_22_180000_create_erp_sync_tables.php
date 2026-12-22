<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP employee sync: one row per run (its counts and outcome), the rows of a
 * run that could not be saved, and on each employee a fingerprint of the ERP
 * row last applied, so unchanged employees are skipped on the next run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('trigger', 20); // ErpSyncTrigger
            $table->string('status', 20)->default('queued')->index(); // ErpSyncStatus
            $table->boolean('dry_run')->default(false);
            $table->json('counts')->nullable();
            $table->string('message', 1000)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'created_at']);
        });

        Schema::create('erp_sync_errors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('erp_sync_run_id')->constrained()->cascadeOnDelete();
            $table->string('employee_no', 64)->nullable();
            $table->string('field', 100)->nullable();
            $table->string('message', 500);
            $table->boolean('row_skipped')->default(false);
            $table->timestamps();

            $table->index(['erp_sync_run_id', 'employee_no']);
        });

        Schema::table('employees', function (Blueprint $table): void {
            $table->char('erp_row_hash', 40)->nullable()->after('other_info');
            $table->timestamp('erp_synced_at')->nullable()->after('erp_row_hash');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropColumn(['erp_row_hash', 'erp_synced_at']);
        });
        Schema::dropIfExists('erp_sync_errors');
        Schema::dropIfExists('erp_sync_runs');
    }
};
