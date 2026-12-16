<?php

declare(strict_types=1);

use Database\Migrations\Support\EmployeeComplianceView;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/Support/EmployeeComplianceView.php';

return new class extends Migration
{
    public function up(): void
    {
        EmployeeComplianceView::drop();
        Schema::table('employee_identity_documents', function (Blueprint $table): void {
            $table->foreignId('back_file_id')->nullable()->after('file_id')->constrained('files')->nullOnDelete();
        });
        EmployeeComplianceView::create();
    }

    public function down(): void
    {
        EmployeeComplianceView::drop();
        Schema::table('employee_identity_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('back_file_id');
        });
        EmployeeComplianceView::create();
    }
};
