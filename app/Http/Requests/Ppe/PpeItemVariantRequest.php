<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Enums\PpeCategory;
use App\Models\PpeItemVariant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or change (PATCH) one colour / size / category of a PPE item. */
final class PpeItemVariantRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can($this->isMethod('POST') ? 'ppe.items.add' : 'ppe.items.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var PpeItemVariant|null $variant */
        $variant = $this->route('variant');

        return [
            'colour' => ['sometimes', 'nullable', 'string', 'max:30'],
            'size' => ['sometimes', 'nullable', 'string', 'max:10'],
            'category' => ['sometimes', 'nullable', Rule::enum(PpeCategory::class)],
            'erp_item_code' => ['sometimes', 'nullable', 'string', 'max:20', Rule::unique('ppe_item_variants', 'erp_item_code')->ignore($variant?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['erp_item_code.unique' => 'This ERP item code is already used by another variant.'];
    }
}
