<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The timekeeper's out when it is far from the last punch. It is only shown next
 * to the punch: which of the two counts is not decided yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->dateTime('erp_other_out_at')->nullable()->after('erp_minutes'); // UTC; null = no difference, or nothing in the ERP
        });
    }

    public function down(): void
    {
        Schema::table('attendance_work_days', function (Blueprint $table): void {
            $table->dropColumn('erp_other_out_at');
        });
    }
};
