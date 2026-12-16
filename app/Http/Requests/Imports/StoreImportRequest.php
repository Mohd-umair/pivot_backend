<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Models\ImportBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/** Upload of the HR .xlsx (content-sniffed, size-limited). */
final class StoreImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('run', ImportBatch::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // `mimes` checks the detected content type, not just the extension.
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.(int) config('induction.imports.max_upload_kb', 20480)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.mimes' => 'Upload the HR list as an Excel .xlsx file.',
            // PHP rejected the upload before Laravel saw it (usually upload_max_filesize / post_max_size).
            'file.uploaded' => 'The server did not receive the file. It may be larger than the server\'s upload limit; ask IT to raise upload_max_filesize and post_max_size in PHP.',
        ];
    }

    public function upload(): UploadedFile
    {
        /** @var UploadedFile $file */
        $file = $this->file('file');

        return $file;
    }
}
