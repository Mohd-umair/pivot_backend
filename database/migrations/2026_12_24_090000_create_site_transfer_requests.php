<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Requests to move a worker to the site where they punch; someone must press OK. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_transfer_requests', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_project_id')->nullable()->constrained('projects')->nullOnDelete(); // null: had no project
            $table->foreignId('to_project_id')->nullable()->constrained('projects')->nullOnDelete(); // set by OK
            $table->string('status', 20)->default('pending'); // SiteTransferStatus
            $table->string('device_name', 100);
            $table->unsignedSmallInteger('days'); // in a row at the site
            $table->date('since');
            $table->date('last_day'); // latest punch day seen there
            $table->dateTime('last_punch_at'); // UTC
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 500)->nullable(); // why it was rejected
            // After OK: the app's project stays until the ERP's own project value changes from this one.
            $table->boolean('erp_waiting')->default(false);
            $table->foreignId('erp_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'status']);
            $table->index(['employee_id', 'status']);
            $table->index(['company_id', 'erp_waiting']);
        });

        // The project(s) of the device: more than one at a shared gate, then OK asks which.
        Schema::create('site_transfer_request_project', function (Blueprint $table): void {
            $table->foreignId('site_transfer_request_id')->constrained(indexName: 'str_project_request_fk')->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->primary(['site_transfer_request_id', 'project_id'], 'str_project_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_transfer_request_project');
        Schema::dropIfExists('site_transfer_requests');
    }
};
