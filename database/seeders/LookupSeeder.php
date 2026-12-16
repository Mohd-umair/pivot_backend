<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\CertificateType;
use App\Models\DiseaseType;
use App\Models\IncidentType;
use App\Models\InjuryType;
use App\Models\Nationality;
use App\Models\PpeItem;
use App\Models\ViolationType;
use Illuminate\Database\Seeder;

/**
 * Starting lookup values. Idempotent: only adds values that do not exist yet
 * and never overwrites what admins changed in the UI.
 */
class LookupSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array{certificate_types: list<string>, violation_types: array<string, string>, incident_types: list<string>, injury_types: list<string>, disease_types: array<string, string>, ppe_items: list<string>} $data */
        $data = require __DIR__.'/data/lookups.php';

        foreach ($data['certificate_types'] as $name) {
            CertificateType::withTrashed()->firstOrCreate(['name' => $name]);
        }
        foreach ($data['violation_types'] as $name => $severity) {
            ViolationType::withTrashed()->firstOrCreate(['name' => $name], ['default_severity' => $severity]);
        }
        foreach ($data['incident_types'] as $name) {
            IncidentType::withTrashed()->firstOrCreate(['name' => $name]);
        }
        foreach ($data['injury_types'] as $name) {
            InjuryType::withTrashed()->firstOrCreate(['name' => $name]);
        }
        foreach ($data['disease_types'] as $name => $category) {
            DiseaseType::withTrashed()->firstOrCreate(['name' => $name], ['category' => $category]);
        }
        foreach ($data['ppe_items'] as $name) {
            PpeItem::withTrashed()->firstOrCreate(['name' => $name]);
        }

        /** @var array<string, string> $countries */
        $countries = require __DIR__.'/data/nationalities.php';
        foreach ($countries as $iso2 => $name) {
            Nationality::withTrashed()->firstOrCreate(['iso2' => $iso2], ['name' => $name]);
        }
    }
}
