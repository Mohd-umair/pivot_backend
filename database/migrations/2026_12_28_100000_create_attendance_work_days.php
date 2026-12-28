<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance for the daily manpower records.
 *
 * attendance_punches: every punch of the last days, copied as it is. Old ones are cleared.
 * attendance_work_days: one row per person and working day (in, out, hours). Kept for good.
 *
 * Both hold the punch number, so people who are not in the employee list
 * (supplier workers) are there too. Machine data: no author columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_punches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('punch_no', 30); // BioTime emp_code, in capitals
            $table->dateTime('punched_at'); // UTC
            $table->foreignId('attendance_device_id')->constrained()->cascadeOnDelete();

            $table->index(['company_id', 'punch_no', 'punched_at']);
            $table->index(['company_id', 'punched_at']);
        });

        Schema::create('attendance_work_days', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('punch_no', 30);
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete(); // null = not in the employee list
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete(); // null = not known
            $table->date('work_date'); // the day the shift started
            $table->string('shift', 10); // WorkShift
            $table->dateTime('in_at'); // UTC, first punch
            $table->dateTime('out_at')->nullable(); // UTC, last punch
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->unsignedSmallInteger('punches');
            $table->foreignId('in_device_id')->nullable()->constrained('attendance_devices')->nullOnDelete();
            $table->foreignId('out_device_id')->nullable()->constrained('attendance_devices')->nullOnDelete();
            $table->boolean('is_incomplete')->default(false); // the shift is over and has no usable out punch
            $table->timestamps();

            $table->unique(['company_id', 'punch_no', 'work_date']);
            $table->index(['company_id', 'work_date', 'project_id']);
            $table->index(['employee_id', 'work_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_work_days');
        Schema::dropIfExists('attendance_punches');
    }
};
