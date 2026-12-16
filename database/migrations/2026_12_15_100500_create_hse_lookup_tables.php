<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Remaining admin-editable lookups (schema section 1): what HSE and Medical
| pick from. Values users may add are tables, never enums.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificate_types', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 150)->unique();
            $table->unsignedSmallInteger('validity_months')->nullable(); // NULL = no expiry
            $table->boolean('issuing_body_required')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('violation_types', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 150)->unique();
            $table->string('default_severity', 10)->default('verbal'); // WarningLevel
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        foreach (['incident_types', 'injury_types', 'ppe_items'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->ulid('public_id')->unique();
                $table->string('name', 150)->unique();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        Schema::create('disease_types', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('name', 150)->unique();
            $table->string('category', 15); // DiseaseCategory: chronic | occupational
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['disease_types', 'ppe_items', 'injury_types', 'incident_types', 'violation_types', 'certificate_types'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
