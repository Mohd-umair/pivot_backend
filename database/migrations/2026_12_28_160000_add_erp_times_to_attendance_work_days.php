<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The missing half of a day with one punch, from the timekeeper's record in the ERP.
 * The punch columns stay as they are, so what the machine said is never lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->dateTime('erp_in_at')->nullable()->after('is_incomplete'); // UTC; set when the punch was the out
            $table->dateTime('erp_out_at')->nullable()->after('erp_in_at'); // UTC; set when the punch was the in
            $table->unsignedSmallInteger('erp_minutes')->nullable()->after('erp_out_at'); // hours with the ERP time; null = not filled
        });
    }

    public function down(): void
    {
        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->dropColumn(['erp_in_at', 'erp_out_at', 'erp_minutes']);
        });
    }
};
