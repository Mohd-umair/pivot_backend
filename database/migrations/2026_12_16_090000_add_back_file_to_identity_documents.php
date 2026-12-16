<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identity documents get a second copy: file_id stays the front (or the only
 * copy, e.g. a PDF), back_file_id holds the back side (passport, Emirates ID).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_identity_documents', function (Blueprint $table): void {
            $table->foreignId('back_file_id')->nullable()->after('file_id')->constrained('files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employee_identity_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('back_file_id');
        });
    }
};
