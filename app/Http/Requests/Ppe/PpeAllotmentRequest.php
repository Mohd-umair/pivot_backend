<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Services\Ppe\PpeAllotmentService;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * PPE the central store sends to a project (ppe.stock.add / edit, company-wide only):
 * project, date, delivery note / reference, remarks and one or more lines
 * (item, colour / size, quantity). PATCH sends only what changed; lines, when
 * sent, replace the old ones.
 *
 * @phpstan-import-type AllotmentData from PpeAllotmentService
 */
final class PpeAllotmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'ppe.stock.add' : 'ppe.stock.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'project' => [$required, 'string', Rule::exists('projects', 'public_id')->whereNull('deleted_at')],
            'allotted_on' => [$required, 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.BusinessDate::today()],
            'reference' => ['sometimes', 'nullable', 'string', 'max:50'],
            'remarks' => ['sometimes', 'nullable', 'string', 'max:255'],
            'items' => [$required, 'array', 'min:1', 'max:100'],
            'items.*.item' => ['required', 'string', Rule::exists('ppe_items', 'public_id')->whereNull('deleted_at')->where('is_active', true)],
            'items.*.variant' => ['nullable', 'string', Rule::exists('ppe_item_variants', 'public_id')->whereNull('deleted_at')->where('is_active', true)],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function messages(): array
    {
        return [
            'project.required' => 'Choose the project the PPE goes to.',
            'items.required' => 'Add at least one PPE item.',
            'items.min' => 'Add at least one PPE item.',
        ];
    }

    /** @return AllotmentData */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        $out = array_intersect_key($data, array_flip(['allotted_on', 'reference', 'remarks']));

        if (isset($data['project']) && is_string($data['project'])) {
            $out['project_id'] = (int) DB::table('projects')->where('public_id', $data['project'])->value('id');
        }

        if (isset($data['items']) && is_array($data['items'])) {
            /** @var list<array{item: string, variant?: string|null, qty: int|string}> $lines */
            $lines = $data['items'];
            $items = DB::table('ppe_items')->whereIn('public_id', array_column($lines, 'item'))->pluck('id', 'public_id');
            $variants = DB::table('ppe_item_variants')
                ->whereIn('public_id', array_filter(array_column($lines, 'variant')))
                ->pluck('id', 'public_id');
            $out['items'] = array_values(array_map(static fn (array $line): array => [
                'ppe_item_id' => (int) $items[$line['item']],
                'ppe_item_variant_id' => isset($line['variant']) && is_string($line['variant']) ? (int) $variants[$line['variant']] : null,
                'qty' => (int) $line['qty'],
            ], $lines));
        }

        /** @var AllotmentData */
        return $out;
    }
}
