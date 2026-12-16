<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medical;

use App\Http\Controllers\Controller;
use App\Models\DiseaseType;
use Illuminate\Http\JsonResponse;

/** Dropdown data for the medical forms: active disease types (admin-editable lookup). */
final class MedicalOptionsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => [
            'disease_types' => DiseaseType::query()->active()->orderBy('category')->orderBy('name')
                ->get(['public_id', 'name', 'category'])
                ->map(static fn (DiseaseType $t): array => [
                    'id' => $t->public_id,
                    'name' => $t->name,
                    'category' => $t->category->value,
                ])->values()->all(),
        ]]);
    }
}
