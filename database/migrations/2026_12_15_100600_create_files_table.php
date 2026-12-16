<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Uploaded files (photos, ID copies, certificates, health registers, imports).
| Bytes live on a PRIVATE disk outside the web root; they are only ever
| served through a permission-checked, logged download endpoint.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('disk', 30);
            $table->string('path', 500);
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64)->index();
            $table->string('category', 30)->index(); // FileCategory
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        // FKs for file columns created before this table. SQLite (tests) cannot add FKs to existing tables.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('employees', function (Blueprint $table): void {
                $table->foreign('photo_file_id')->references('id')->on('files')->nullOnDelete();
            });
            Schema::table('companies', function (Blueprint $table): void {
                $table->foreign('logo_file_id')->references('id')->on('files')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            Schema::table('companies', function (Blueprint $table): void {
                $table->dropForeign(['logo_file_id']);
            });
            Schema::table('employees', function (Blueprint $table): void {
                $table->dropForeign(['photo_file_id']);
            });
        }
        Schema::dropIfExists('files');
    }
};
