<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance from BioTime: the punch devices and the project(s) each stands
 * on, one row per employee, device and day, and the updates that filled them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_devices', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('serial', 50);
            $table->string('name', 100)->nullable(); // as in BioTime, e.g. "P-165 - Face L1"
            $table->string('area', 100)->nullable();
            $table->boolean('is_counted')->default(false); // false = its punches are left out of the report
            $table->string('checked_name', 100)->nullable(); // the name when its projects were last set
            $table->boolean('clock_wrong')->default(false); // it recently sent punches dated in the future
            $table->dateTime('last_punch_at')->nullable(); // UTC
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'serial']);
        });

        // One device can stand at the shared gate of several projects.
        Schema::create('attendance_device_project', function (Blueprint $table): void {
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->primary(['attendance_device_id', 'project_id']);
        });

        // Machine data, rewritten day by day: no public id, author or soft delete.
        Schema::create('attendance_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();
            $table->date('work_date'); // calendar day at the site
            $table->unsignedInteger('punches');
            $table->dateTime('last_punch_at'); // UTC

            $table->unique(['employee_id', 'work_date', 'attendance_device_id'], 'attendance_days_unique');
            $table->index('work_date');
        });

        Schema::create('attendance_syncs', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('queued')->index(); // AttendanceSyncStatus
            $table->json('counts')->nullable();
            $table->string('message', 1000)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_syncs');
        Schema::dropIfExists('attendance_days');
        Schema::dropIfExists('attendance_device_project');
        Schema::dropIfExists('attendance_devices');
    }
};
