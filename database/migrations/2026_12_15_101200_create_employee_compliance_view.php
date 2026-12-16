<?php

declare(strict_types=1);

use Database\Migrations\Support\EmployeeComplianceView;
use Illuminate\Database\Migrations\Migration;

require_once __DIR__.'/Support/EmployeeComplianceView.php';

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
        EmployeeComplianceView::create();
    }

    public function down(): void
    {
        EmployeeComplianceView::drop();
    }
};
