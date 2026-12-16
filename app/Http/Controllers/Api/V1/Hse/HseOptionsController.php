<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Contracts\Settings\SettingsRepository;
use App\Http\Controllers\Controller;
use App\Models\CertificateType;
use App\Models\IncidentType;
use App\Models\InjuryType;
use App\Models\PpeItem;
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
            'ppe_items' => $named(PpeItem::class),
            'refresher_months' => max(1, $settings->integer('refresher_months', 6)),
            'due_soon_days' => max(0, $settings->integer('due_soon_days', 30)),
        ]]);
    }
}
