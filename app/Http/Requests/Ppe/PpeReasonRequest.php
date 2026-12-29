<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Models\PpeReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or change (PATCH, every field optional) a PPE reason. */
final class PpeReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'ppe.reasons.add' : 'ppe.reasons.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        /** @var PpeReason|null $reason */
        $reason = $this->route('ppeReason');

        return [
            'name' => [$required, 'string', 'max:100', Rule::unique('ppe_reasons', 'name')->ignore($reason?->id)],
            'deducts' => [$required, 'boolean'],
            'deduction_amount' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999.99', 'decimal:0,2'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.unique' => 'A reason with this name already exists.'];
    }

    /**
     * Validated values; a reason the worker does not pay for keeps no amount.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        /** @var array<string, mixed> $values */
        $values = $this->validated();
        /** @var PpeReason|null $reason */
        $reason = $this->route('ppeReason');
        $deducts = array_key_exists('deducts', $values) ? (bool) $values['deducts'] : (bool) $reason?->deducts;
        if (! $deducts) {
            $values['deduction_amount'] = null;
        }

        return $values;
    }
}
