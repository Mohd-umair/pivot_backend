<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Excel import results (schema section 5) and Laravel's notifications table
| (for the alert bell). jobs / failed_jobs / job_batches already exist.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('file_id')->constrained('files')->restrictOnDelete();
            $table->string('type', 30); // ImportType
            $table->string('status', 20)->default('uploaded'); // ImportStatus
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('ok_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            $table->json('summary')->nullable(); // preview: new projects / positions awaiting confirmation
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });

        Schema::create('import_row_errors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row_no');
            $table->string('column', 100)->nullable();
            $table->string('message', 500);
            $table->json('row_data')->nullable(); // the original cells, for the downloadable error report
            $table->timestamps();

            $table->index(['import_batch_id', 'row_no']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('import_row_errors');
        Schema::dropIfExists('import_batches');
    }
};
