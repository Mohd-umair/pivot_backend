<?php

declare(strict_types=1);

namespace App\Http\Requests\Hse;

use App\Enums\PpeIssueType;
use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\PpeReason;
use App\Services\Ppe\PpeWorkerStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * PPE handed to one worker: issue type, date, reason and one or more lines
 * (item, variant, qty, size). A new issue needs a reason; a reason the worker
 * pays for needs an amount (typed, or the reason's usual one); an item the
 * worker still holds well within its validity needs give_anyway.
 */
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
            'reason' => [$this->isUpdate() ? 'sometimes' : 'required', 'string', self::lookup('ppe_reasons')],
            'give_anyway' => ['sometimes', 'boolean'],
            'deduction_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
            'remarks' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one PPE item.',
            'items.min' => 'Add at least one PPE item.',
            'reason.required' => 'Choose why the PPE is given.',
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $this->checkDeduction($validator);
            if (! $this->isUpdate() && ! $this->boolean('give_anyway')) {
                $this->checkStillValid($validator);
            }
        }];
    }

    /** The worker pays but no amount is known: ask for one. */
    private function checkDeduction(Validator $validator): void
    {
        $reasonId = $this->input('reason');
        if (! is_string($reasonId) || $this->filled('deduction_amount')) {
            return;
        }
        $reason = PpeReason::query()->where('public_id', $reasonId)->first();
        if ($reason !== null && $reason->deducts && $reason->deduction_amount === null) {
            $validator->errors()->add('deduction_amount', 'Type the amount the worker pays for "'.$reason->name.'".');
        }
    }

    /** Lines whose item the worker still holds beyond the due-soon window on the new issue date. */
    private function checkStillValid(Validator $validator): void
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');
        /** @var list<array{item: string}> $lines */
        $lines = $this->input('items');
        $items = PpeItem::query()->whereIn('public_id', array_column($lines, 'item'))->pluck('id', 'public_id');
        $held = app(PpeWorkerStatus::class)->stillValid($employee, $items->values()->all(), (string) $this->input('issued_on'));

        foreach ($lines as $i => $line) {
            $last = $held[$items[$line['item']] ?? 0] ?? null;
            if ($last !== null) {
                $validator->errors()->add("items.{$i}.item", sprintf(
                    'Still valid: given on %s, valid until %s. Tick Give anyway to give it again.',
                    $last->issue->issued_on->format('d M Y'),
                    $last->expires_on?->format('d M Y'),
                ));
            }
        }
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
