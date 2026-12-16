<?php

declare(strict_types=1);

use Database\Migrations\Support\EmployeeComplianceView;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/EmployeeComplianceView.php';

/**
 * Passport back image: file_id stays the front (or the only copy), back_file_id
 * holds the back. Skips the column when it is already there (a database that
 * ran the duplicate 2026_12_16_090000 migration, now removed).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('employee_identity_documents', 'back_file_id')) {
            return;
        }

        EmployeeComplianceView::drop();
        Schema::table('employee_identity_documents', function (Blueprint $table): void {
            $table->foreignId('back_file_id')->nullable()->after('file_id')->constrained('files')->nullOnDelete();
        });
        EmployeeComplianceView::create();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('employee_identity_documents', 'back_file_id')) {
            return;
        }

        EmployeeComplianceView::drop();
        Schema::table('employee_identity_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('back_file_id');
        });
        EmployeeComplianceView::create();
    }
};
