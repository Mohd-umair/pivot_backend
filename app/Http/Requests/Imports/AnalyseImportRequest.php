<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Imports\Employees\ImportField;
use App\Models\ImportBatch;
use Illuminate\Foundation\Http\FormRequest;

/** Re-run the preview with a different column mapping (field => 0-based column index or null). */
final class AnalyseImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $batch = $this->route('importBatch');

        return $batch instanceof ImportBatch && ($this->user()?->can('manage', $batch) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['mapping' => ['required', 'array:'.implode(',', array_map(fn (ImportField $f): string => $f->value, ImportField::cases()))]];
        foreach (ImportField::cases() as $field) {
            $rules["mapping.{$field->value}"] = ['present', 'nullable', 'integer', 'min:0', 'max:500'];
        }

        return $rules;
    }

    /** @return array<string, int|null> */
    public function mapping(): array
    {
        $mapping = [];
        foreach (ImportField::cases() as $field) {
            $value = $this->input("mapping.{$field->value}");
            $mapping[$field->value] = $value === null ? null : (int) $value;
        }

        return $mapping;
    }
}
