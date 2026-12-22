<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Models\ImportBatch;
use Illuminate\Foundation\Http\FormRequest;

/** Confirm a previewed import; say whether missing projects / positions / departments may be created. */
final class ConfirmImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $batch = $this->route('importBatch');

        return $batch instanceof ImportBatch && ($this->user()?->can('manage', $batch) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'create_projects' => ['required', 'boolean'],
            'create_positions' => ['required', 'boolean'],
            'create_departments' => ['sometimes', 'boolean'], // yes when left out
        ];
    }
}
