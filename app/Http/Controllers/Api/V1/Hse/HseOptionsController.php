<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Contracts\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Models\CertificateType;
use App\Models\IncidentType;
use App\Models\InjuryType;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\PpeReason;
use App\Models\ViolationType;
use Illuminate\Http\JsonResponse;

/**
 * Dropdown data for the HSE forms: active lookups (admin-editable data, not
 * enums) and the settings the forms preview with (refresher months).
 */
final class HseOptionsController extends Controller
{
    public function __invoke(SettingsRepository $settings): JsonResponse
    {
        $named = static fn (string $model): array => $model::query()
            ->where('is_active', true)->orderBy('name')
            ->get(['public_id', 'name'])
            ->map(static fn ($row): array => ['id' => $row->public_id, 'name' => $row->name])
            ->values()->all();

        return response()->json(['data' => [
            'certificate_types' => CertificateType::query()->where('is_active', true)->orderBy('name')
                ->get(['public_id', 'name', 'validity_months'])
                ->map(static fn (CertificateType $t): array => [
                    'id' => $t->public_id,
                    'name' => $t->name,
                    'validity_months' => $t->validity_months,
                ])->values()->all(),
            'violation_types' => ViolationType::query()->where('is_active', true)->orderBy('name')
                ->get(['public_id', 'name', 'default_severity'])
                ->map(static fn (ViolationType $t): array => [
                    'id' => $t->public_id,
                    'name' => $t->name,
                    'default_severity' => $t->default_severity->value,
                ])->values()->all(),
            'incident_types' => $named(IncidentType::class),
            'injury_types' => $named(InjuryType::class),
            // In settings order, with validity and active variants (colour, size, labour/staff).
            'ppe_items' => PpeItem::query()->where('is_active', true)
                ->with(['variants' => fn ($q) => $q->where('is_active', true)->orderBy('category')->orderBy('colour')->orderBy('size')])
                ->orderBy('sort_order')->orderBy('name')->get()
                ->map(static fn (PpeItem $i): array => [
                    'id' => $i->public_id,
                    'name' => $i->name,
                    'validity_days' => $i->validity_days,
                    'variants' => $i->variants->map(static fn (PpeItemVariant $v): array => [
                        'id' => $v->public_id,
                        'label' => $v->label(),
                        'colour' => $v->colour,
                        'size' => $v->size,
                    ])->values()->all(),
                ])->values()->all(),
            'ppe_reasons' => PpeReason::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
                ->map(static fn (PpeReason $r): array => [
                    'id' => $r->public_id,
                    'name' => $r->name,
                    'deducts' => $r->deducts,
                    'deduction_amount' => $r->deduction_amount === null ? null : (float) $r->deduction_amount,
                ])->values()->all(),
            'refresher_months' => max(1, $settings->integer('refresher_months', 6)),
            'due_soon_days' => max(0, $settings->integer('due_soon_days', 30)),
        ]]);
    }
}
