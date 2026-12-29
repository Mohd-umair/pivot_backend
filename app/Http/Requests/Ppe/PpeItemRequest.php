<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Models\PpeItem;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or change (PATCH, every field optional) a PPE item. */
final class PpeItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'ppe.items.add' : 'ppe.items.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        /** @var PpeItem|null $item */
        $item = $this->route('ppeItem');

        return [
            'name' => [$required, 'string', 'max:150', Rule::unique('ppe_items', 'name')->ignore($item?->id)],
            'validity_days' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:3650'],
            'unit' => [$required, Rule::in(['NOS', 'PAIR', 'CTN', 'BOX'])],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
            // Change only: work out the expiry of PPE already given again, from its issue date.
            ...($this->isMethod('POST') ? [] : ['apply_to_given' => ['sometimes', 'boolean']]),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['name.unique' => 'An item with this name already exists.'];
    }
}
