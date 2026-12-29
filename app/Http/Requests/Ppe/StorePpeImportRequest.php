<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Upload of a PPE item list (.xlsx, content-sniffed, max 5 MB). */
final class StorePpeImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ppe.items.import') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:xlsx', 'max:5120']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['file.mimes' => 'Upload the item list as an Excel .xlsx file.'];
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
