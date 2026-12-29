<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Models\PpeKit;
use App\Services\Ppe\PpeKitService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Create (POST) or change (PATCH, every field optional) a standard PPE kit:
 * name, Active and its lines (item, optional colour / size, quantity).
 * Lines, when sent, replace the old ones.
 *
 * @phpstan-import-type KitData from PpeKitService
 */
final class PpeKitRequest extends FormRequest
{
    public const int MAX_LINES = 30;

    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'ppe.kits.add' : 'ppe.kits.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        /** @var PpeKit|null $kit */
        $kit = $this->route('ppeKit');

        return [
            'name' => [$required, 'string', 'max:100', Rule::unique('ppe_kits', 'name')->whereNull('deleted_at')->ignore($kit?->id)],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
            'items' => [$required, 'array', 'min:1', 'max:'.self::MAX_LINES],
            'items.*.item' => ['required', 'string', Rule::exists('ppe_items', 'public_id')->whereNull('deleted_at')->where('is_active', true)],
            'items.*.variant' => ['nullable', 'string', Rule::exists('ppe_item_variants', 'public_id')->whereNull('deleted_at')->where('is_active', true)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.unique' => 'A kit with this name already exists.',
            'items.required' => 'Add at least one PPE item.',
            'items.min' => 'Add at least one PPE item.',
        ];
    }

    /** @return KitData */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        $out = array_intersect_key($data, array_flip(['name', 'sort_order', 'is_active']));
        if (isset($out['name']) && is_string($out['name'])) {
            $out['name'] = trim($out['name']);
        }

        if (isset($data['items']) && is_array($data['items'])) {
            /** @var list<array{item: string, variant?: string|null, qty: int|string}> $lines */
            $lines = array_values($data['items']);
            $items = DB::table('ppe_items')->whereIn('public_id', array_column($lines, 'item'))->pluck('id', 'public_id');
            $variants = DB::table('ppe_item_variants')
                ->whereIn('public_id', array_filter(array_column($lines, 'variant')))
                ->pluck('id', 'public_id');
            $out['items'] = array_map(static fn (array $line): array => [
                'ppe_item_id' => (int) $items[$line['item']],
                'ppe_item_variant_id' => isset($line['variant']) && is_string($line['variant']) ? (int) $variants[$line['variant']] : null,
                'qty' => (int) $line['qty'],
            ], $lines);
        }

        /** @var KitData */
        return $out;
    }
}
