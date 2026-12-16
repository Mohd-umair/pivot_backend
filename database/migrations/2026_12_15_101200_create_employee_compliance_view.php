<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| v_employee_compliance: one row per active employee with the DATES that
| drive compliance. Valid / Due soon / Overdue / Missing is decided in PHP
| (ComplianceStatus::fromDueDate) against today in Asia/Dubai and the
| due_soon_days SETTING, so thresholds stay configurable and the SQL stays
| portable (MySQL in production, SQLite in tests).
|
| "Nearest certificate / ID expiry" uses only the LATEST record per type,
| so a renewed certificate hides the expired one it replaced.
| If this gets slow past ~100k employees, materialise it nightly.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_employee_compliance');
        DB::statement(<<<'SQL'
            CREATE VIEW v_employee_compliance AS
            SELECT
                e.id AS employee_id,
                e.company_id,
                e.current_project_id,
                e.contract_type,
                (SELECT MAX(i.conducted_on) FROM inductions i
                    WHERE i.employee_id = e.id AND i.deleted_at IS NULL) AS last_induction_on,
                (SELECT MAX(i.next_refresher_due) FROM inductions i
                    WHERE i.employee_id = e.id AND i.deleted_at IS NULL) AS next_refresher_due,
                (SELECT MIN(c.expires_on) FROM employee_certificates c
                    WHERE c.employee_id = e.id AND c.deleted_at IS NULL AND c.expires_on IS NOT NULL
                      AND NOT EXISTS (
                          SELECT 1 FROM employee_certificates c2
                          WHERE c2.employee_id = c.employee_id
                            AND c2.certificate_type_id = c.certificate_type_id
                            AND c2.deleted_at IS NULL
                            AND (c2.expires_on IS NULL OR c2.expires_on > c.expires_on)
                      )) AS nearest_certificate_expiry,
                (SELECT MIN(d.expiry_date) FROM employee_identity_documents d
                    WHERE d.employee_id = e.id AND d.deleted_at IS NULL AND d.expiry_date IS NOT NULL
                      AND NOT EXISTS (
                          SELECT 1 FROM employee_identity_documents d2
                          WHERE d2.employee_id = d.employee_id
                            AND d2.doc_type = d.doc_type
                            AND d2.deleted_at IS NULL
                            AND (d2.expiry_date IS NULL OR d2.expiry_date > d.expiry_date)
                      )) AS nearest_id_expiry,
                CASE WHEN e.date_of_birth IS NULL OR e.nationality_id IS NULL
                      OR NOT EXISTS (SELECT 1 FROM employee_emergency_contacts ec
                                     WHERE ec.employee_id = e.id AND ec.deleted_at IS NULL)
                     THEN 1 ELSE 0 END AS missing_hr,
                CASE WHEN NOT EXISTS (SELECT 1 FROM inductions i
                                      WHERE i.employee_id = e.id AND i.deleted_at IS NULL)
                     THEN 1 ELSE 0 END AS missing_hse,
                CASE WHEN NOT EXISTS (SELECT 1 FROM medical_screenings m
                                      WHERE m.employee_id = e.id AND m.deleted_at IS NULL)
                     THEN 1 ELSE 0 END AS missing_medical
            FROM employees e
            WHERE e.deleted_at IS NULL AND e.status = 'active'
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS v_employee_compliance');
    }
};
