<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Enums\PpeIssueType;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** PPE handed to one worker: issue type, date and one or more lines (item, qty, size). */
final class PpeIssueRequest extends HseRecordRequest
{
    /** The PPE role (ppe.issue) may give PPE without the rest of the HSE part. */
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee instanceof Employee && ($this->user()?->can('issuePpe', $employee) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'issue_type' => [$this->required(), Rule::enum(PpeIssueType::class)],
            'issued_on' => [$this->required(), ...self::pastDate()],
            'items' => [$this->required(), 'array', 'min:1', 'max:30'],
            'items.*.item' => ['required', 'string', self::lookup('ppe_items')],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.size' => ['nullable', 'string', 'max:20'],
            'items.*.variant' => ['nullable', 'string', Rule::exists('ppe_item_variants', 'public_id')->whereNull('deleted_at')->where('is_active', true)],
            'reason' => ['sometimes', 'nullable', 'string', self::lookup('ppe_reasons')],
            'deduction_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
            'remarks' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['items.required' => 'Add at least one PPE item.', 'items.min' => 'Add at least one PPE item.'];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        /** @var array<string, mixed> $data */
        $data = $this->validated();
        if (isset($data['items']) && is_array($data['items'])) {
            $ids = DB::table('ppe_items')->pluck('id', 'public_id');
            $variants = DB::table('ppe_item_variants')
                ->whereIn('public_id', array_filter(array_column($data['items'], 'variant')))
                ->pluck('id', 'public_id');
            $data['items'] = array_values(array_map(static fn (array $line): array => [
                'ppe_item_id' => (int) $ids[$line['item']],
                'ppe_item_variant_id' => isset($line['variant']) && is_string($line['variant']) ? (int) $variants[$line['variant']] : null,
                'qty' => (int) $line['qty'],
                'size' => isset($line['size']) && is_string($line['size']) ? $line['size'] : null,
            ], $data['items']));
        }

        return self::resolveLookups($data, ['reason' => ['ppe_reasons', 'ppe_reason_id']]);
    }
}
