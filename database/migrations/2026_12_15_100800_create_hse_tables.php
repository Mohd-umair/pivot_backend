<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| HSE part (schema section 3). Every repeating item is its own child table
| with dates, which replaces the fixed "Certificate 1 / 2 / 3" columns,
| keeps full history and turns alerts into plain date queries.
*/
return new class extends Migration
{
    public function up(): void
    {
        // The QR holds ONLY tag_code (random, unguessable). A lost helmet gets a new code.
        Schema::create('helmet_tags', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('tag_code', 32)->unique();
            $table->string('status', 10)->default('active'); // HelmetTagStatus
            $table->timestamp('issued_at');
            $table->timestamp('printed_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        Schema::create('inductions', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('induction_type', 10); // InductionType
            $table->date('conducted_on');
            $table->string('conducted_by', 150)->nullable();
            $table->date('next_refresher_due')->nullable(); // conducted_on + settings.refresher_months, set by the app
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'conducted_on']);
            $table->index('next_refresher_due');
            $table->index(['project_id', 'conducted_on']);
        });

        Schema::create('ppe_issues', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('issue_type', 12); // PpeIssueType: new | transferred
            $table->date('issued_on');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'issued_on']);
        });

        Schema::create('ppe_issue_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ppe_issue_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ppe_item_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('qty')->default(1);
            $table->string('size', 20)->nullable();
            $table->timestamps();

            $table->unique(['ppe_issue_id', 'ppe_item_id', 'size']);
        });

        Schema::create('employee_certificates', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('certificate_type_id')->constrained()->restrictOnDelete();
            $table->string('certificate_no', 100)->nullable();
            $table->string('provider', 150)->nullable();
            $table->date('issued_on')->nullable();
            $table->date('expires_on')->nullable(); // derived from the type's validity, editable
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('expires_on');
            $table->index(['employee_id', 'certificate_type_id']);
        });

        Schema::create('hse_violations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('violation_type_id')->constrained()->restrictOnDelete();
            $table->date('occurred_on');
            $table->string('warning_level', 10); // WarningLevel
            $table->text('description')->nullable();
            $table->text('action_taken')->nullable();
            $table->string('reported_by', 150)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'occurred_on']);
            $table->index(['project_id', 'occurred_on']);
        });

        Schema::create('incidents', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('report_no', 50)->unique();
            $table->dateTime('occurred_at');
            $table->foreignId('incident_type_id')->constrained()->restrictOnDelete();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['project_id', 'occurred_at']);
        });

        // One incident can involve several workers, each with their own injury.
        Schema::create('incident_employees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('incident_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('injury_type_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('lost_days')->default(0);
            $table->timestamps();

            $table->unique(['incident_id', 'employee_id']);
            $table->index('employee_id');
        });
    }

    public function down(): void
    {
        foreach (['incident_employees', 'incidents', 'hse_violations', 'employee_certificates', 'ppe_issue_items', 'ppe_issues', 'inductions', 'helmet_tags'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
