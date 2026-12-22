<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remembered Excel layouts: how the columns (and unknown values) of a file with
 * these headings were matched last time. Also marks import problems that did
 * not stop their row (the employee is saved without that one value).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_layouts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // ImportType
            $table->char('fingerprint', 64); // sha256 of the headings in order
            $table->json('mapping'); // field => 0-based column
            $table->json('choices')->nullable(); // field => text in the file => chosen value
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->unsignedBigInteger('deleted_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'type', 'fingerprint']);
        });

        Schema::table('import_row_errors', function (Blueprint $table): void {
            $table->boolean('row_skipped')->default(true)->after('message');
        });
    }

    public function down(): void
    {
        Schema::table('import_row_errors', fn (Blueprint $table) => $table->dropColumn('row_skipped'));
        Schema::dropIfExists('import_layouts');
    }
};
