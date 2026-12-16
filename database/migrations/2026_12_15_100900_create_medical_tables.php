<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Medical part (schema section 4, restricted). Free-text clinical notes are
| encrypted at rest (TEXT + encrypted cast). Only medical.view may read these
| tables, through their own endpoints, and every read is logged.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medical_screenings', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('screening_type', 20); // ScreeningType
            $table->date('screened_on');
            $table->string('result', 25); // ScreeningResult
            $table->text('observations')->nullable(); // encrypted
            $table->string('screened_by', 150)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'screened_on']);
            $table->index(['project_id', 'screening_type']);
        });

        Schema::create('employee_diseases', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('disease_type_id')->constrained()->restrictOnDelete();
            $table->date('diagnosed_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable(); // encrypted
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'is_active']);
        });

        // One per employee; the paper copy stays with the male nurse.
        Schema::create('health_registers', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->date('opened_on');
            $table->string('kept_by', 150)->nullable();
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('health_registers');
        Schema::dropIfExists('employee_diseases');
        Schema::dropIfExists('medical_screenings');
    }
};
