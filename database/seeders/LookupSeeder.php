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
use App\Models\PpeItemVariant;
use App\Models\PpeReason;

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

        /** @var array<string, array{0: int|null, 1: string, 2: list<array{0: string|null, 1: string|null, 2: string|null, 3: string|null}>}> $catalog */
        $catalog = require __DIR__.'/data/ppe_catalog.php';
        $order = 0;
        foreach ($catalog as $name => [$validityDays, $unit, $variants]) {
            $item = PpeItem::withTrashed()->firstOrCreate(
                ['name' => $name],
                ['validity_days' => $validityDays, 'unit' => $unit, 'sort_order' => $order += 10],
            );
            // Items that already existed (Safety helmet, Coverall...) get the catalog values once.
            if (! $item->wasRecentlyCreated && $item->sort_order === 0) {
                $item->update(['validity_days' => $validityDays, 'unit' => $unit, 'sort_order' => $order]);
            }
            foreach ($variants as [$colour, $size, $category, $code]) {
                PpeItemVariant::withTrashed()->firstOrCreate(
                    ['ppe_item_id' => $item->id, 'colour' => $colour, 'size' => $size, 'category' => $category],
                    ['erp_item_code' => $code],
                );
            }
        }

        /** @var list<array{name: string, deducts: bool}> $reasons */
        $reasons = require __DIR__.'/data/ppe_reasons.php';
        foreach ($reasons as $i => $reason) {
            PpeReason::withTrashed()->firstOrCreate(
                ['name' => $reason['name']],
                ['deducts' => $reason['deducts'], 'sort_order' => ($i + 1) * 10],
            );
        }

        /** @var array<string, string> $countries */
        $countries = require __DIR__.'/data/nationalities.php';
        foreach ($countries as $iso2 => $name) {
            Nationality::withTrashed()->firstOrCreate(['iso2' => $iso2], ['name' => $name]);
        }
    }
}
