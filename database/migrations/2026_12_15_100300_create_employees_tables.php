<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Employee core (HR part). current_project_id is a denormalised copy of the
| open assignment for fast filtering; employee_assignments keeps history.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('employee_no', 30)->unique();
            $table->string('full_name');
            $table->string('contract_type', 10);
            $table->date('date_of_birth')->nullable();
            $table->date('joining_date')->nullable();
            $table->foreignId('nationality_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('position_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('current_project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->string('blood_group', 3)->nullable();
            $table->string('status', 10)->default('active');
            $table->unsignedBigInteger('photo_file_id')->nullable();
            $table->text('previous_engagement_note')->nullable();
            $table->text('other_info')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['current_project_id', 'status']);
            $table->index('position_id');
            $table->index('contract_type');
        });

        if (DB::getDriverName() === 'mysql') {
            Schema::table('employees', function (Blueprint $table): void {
                $table->fullText('full_name');
            });
        }

        Schema::create('employee_assignments', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date')->nullable(); // NULL = current
            $table->string('transfer_reason', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'end_date']);
            $table->index(['project_id', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_assignments');
        Schema::dropIfExists('employees');
    }
};
