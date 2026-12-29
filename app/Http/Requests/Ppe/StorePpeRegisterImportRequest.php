<?php

declare(strict_types=1);

namespace App\Http\Requests\Ppe;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Upload of an old site PPE register: ppe.given.import on some project. */
final class StorePpeRegisterImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('ppe.given.import') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'mimes:xlsx', 'max:10240']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['file.mimes' => 'Upload the PPE register as an Excel .xlsx file.'];
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile */
        return $this->file('file');
    }
}
