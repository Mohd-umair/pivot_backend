<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Every business, admin and lookup table carries the full audit set:
|   created_at, updated_at, deleted_at, created_by, updated_by, deleted_by
| ("added by" is created_by). The *_by columns hold users.id with no foreign
| key, like the existing ones: a user row is never hard-deleted, and an audit
| column must never block or cascade anything.
|
| Left out on purpose (see docs/ARCHITECTURE.md, "Audit columns"):
| framework tables (cache, jobs, sessions, migrations, tokens, notifications),
| Spatie pivots and the permissions catalogue (synced from config), the
| append-only logs (activity_log, sensitive_access_logs) and import_row_errors
| (machine output of a batch, replaced on every run).
|
| The map below lists exactly what this migration adds, so down() removes
| exactly that and nothing created by an earlier migration.
*/
return new class extends Migration
{
    private const array ADDS = [
        // Lookups: had timestamps only.
        'certificate_types' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'departments' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'disease_types' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'incident_types' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'injury_types' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'nationalities' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'positions' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'ppe_items' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'violation_types' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        // Child / link rows: had timestamps only.
        'custom_field_values' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'incident_employees' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'ppe_issue_items' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        'user_role_assignments' => ['created_by', 'updated_by', 'deleted_at', 'deleted_by'],
        // Had timestamps + deleted_at.
        'companies' => ['created_by', 'updated_by', 'deleted_by'],
        'files' => ['created_by', 'updated_by', 'deleted_by'],
        // Had updated_by only.
        'settings' => ['created_by', 'deleted_at', 'deleted_by'],
        // Had created_by / updated_by, no soft delete.
        'alert_rules' => ['deleted_at', 'deleted_by'],
        'custom_fields' => ['deleted_at', 'deleted_by'],
        'employee_assignments' => ['deleted_at', 'deleted_by'],
        'helmet_tags' => ['deleted_at', 'deleted_by'],
        'import_batches' => ['deleted_at', 'deleted_by'],
        'roles' => ['deleted_at', 'deleted_by'],
        'webhooks' => ['deleted_at', 'deleted_by'],
        // Had everything except deleted_by.
        'employee_certificates' => ['deleted_by'],
        'employee_diseases' => ['deleted_by'],
        'employee_emergency_contacts' => ['deleted_by'],
        'employee_identity_documents' => ['deleted_by'],
        'employees' => ['deleted_by'],
        'health_registers' => ['deleted_by'],
        'hse_violations' => ['deleted_by'],
        'incidents' => ['deleted_by'],
        'inductions' => ['deleted_by'],
        'medical_screenings' => ['deleted_by'],
        'ppe_issues' => ['deleted_by'],
        'projects' => ['deleted_by'],
        'users' => ['deleted_by'],
    ];

    public function up(): void
    {
        foreach (self::ADDS as $table => $columns) {
            $missing = array_values(array_filter($columns, fn (string $c): bool => ! Schema::hasColumn($table, $c)));
            if ($missing === []) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($missing): void {
                foreach ($missing as $column) {
                    if ($column === 'deleted_at') {
                        $blueprint->softDeletes();
                    } else {
                        $blueprint->unsignedBigInteger($column)->nullable();
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::ADDS as $table => $columns) {
            $present = array_values(array_filter($columns, fn (string $c): bool => Schema::hasColumn($table, $c)));
            if ($present !== []) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($present));
            }
        }
    }
};
