<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use App\Imports\Ppe\PpeImportField;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Preview again with another sheet, header row or mapping
 * (field => 0-based column, or null when the file has no such column).
 * Leave mapping out after changing the sheet or header row to get a new suggestion.
 */
final class AnalysePpeImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ppe.items.import') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $fields = array_map(fn (PpeImportField $f): string => $f->value, PpeImportField::cases());
        $rules = [
            'sheet' => ['required', 'string', 'max:100'],
            'header_row' => ['required', 'integer', 'min:1', 'max:100'],
            'parse_description' => ['sometimes', 'boolean'],
            'mapping' => ['sometimes', 'nullable', 'array:'.implode(',', $fields)],
        ];
        foreach ($fields as $field) {
            $rules["mapping.{$field}"] = ['nullable', 'integer', 'min:0', 'max:500'];
        }

        return $rules;
    }

    /** @return array<string, int|null>|null */
    public function mapping(): ?array
    {
        if (! is_array($this->input('mapping'))) {
            return null;
        }
        $mapping = [];
        foreach (PpeImportField::cases() as $field) {
            $value = $this->input("mapping.{$field->value}");
            $mapping[$field->value] = $value === null ? null : (int) $value;
        }

        return $mapping;
    }
}
