<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| HR sub-records (schema section 2). One table for all identity documents so
| expiry alerts and copies work the same way for every document type.
| doc_number is encrypted at rest; doc_number_hash is a keyed blind index
| (HMAC) that allows exact-match search and uniqueness without decrypting.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_identity_documents', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('doc_type', 20); // IdentityDocumentType
            $table->text('doc_number'); // encrypted cast
            $table->char('doc_number_hash', 64);
            $table->string('provider', 150)->nullable(); // e.g. insurance company
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable()->index();
            $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['doc_type', 'doc_number_hash']);
            $table->index(['employee_id', 'doc_type']);
        });

        Schema::create('employee_emergency_contacts', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('contact_name', 150);
            $table->string('relationship', 50)->nullable();
            $table->string('phone', 30);
            $table->string('alt_phone', 30)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['employee_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_emergency_contacts');
        Schema::dropIfExists('employee_identity_documents');
    }
};
