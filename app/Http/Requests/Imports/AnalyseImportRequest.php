<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Imports\Employees\HrWorkbook;
use App\Imports\Employees\ImportField;
use App\Imports\Employees\LookupIndex;
use App\Models\ImportBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Preview again with what the user chose: sheet, heading row (0 = the sheet has
 * none), columns (field => 0-based column or null) and what unknown values
 * mean. Leaving out the mapping lets the app match the columns itself.
 */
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
        $fields = array_map(fn (ImportField $f): string => $f->value, ImportField::matchable());
        $rules = [
            'sheet' => ['sometimes', 'nullable', 'string', 'max:100'],
            'header_row' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.HrWorkbook::MAX_HEADER_ROW],
            'choices' => ['sometimes', 'nullable', 'array', 'max:1000'],
            'choices.*.field' => ['required', 'string', Rule::in($fields)],
            'choices.*.text' => ['required', 'string', 'max:500'],
            'choices.*.value' => ['present', 'nullable', 'string', 'max:50'],
            'mapping' => ['sometimes', 'nullable', 'array:'.implode(',', array_map(fn (ImportField $f): string => $f->value, ImportField::cases()))],
        ];
        foreach (ImportField::cases() as $field) {
            $rules["mapping.{$field->value}"] = ['nullable', 'integer', 'min:0', 'max:500'];
        }

        return $rules;
    }

    public function sheet(): ?string
    {
        $sheet = $this->validated('sheet');

        return is_string($sheet) ? $sheet : null;
    }

    public function headerRow(): ?int
    {
        $row = $this->validated('header_row');

        return $row === null ? null : (int) $row;
    }

    /** @return array<string, array<string, string|null>>|null field => text => public id / code, null = leave empty */
    public function choices(): ?array
    {
        $list = $this->validated('choices');
        if (! is_array($list)) {
            return null;
        }
        $choices = [];
        foreach ($list as $choice) {
            $choices[$choice['field']][LookupIndex::key($choice['text'])] = $choice['value'];
        }

        return $choices;
    }

    /** @return array<string, int|null>|null */
    public function mapping(): ?array
    {
        if (! is_array($this->input('mapping'))) {
            return null;
        }
        $mapping = [];
        foreach (ImportField::cases() as $field) {
            $value = $this->input("mapping.{$field->value}");
            $mapping[$field->value] = $value === null ? null : (int) $value;
        }

        return $mapping;
    }
}
