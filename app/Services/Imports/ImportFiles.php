<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Enums\FileCategory;
use App\Models\ImportBatch;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Where uploaded import files live: a PRIVATE disk (config induction.imports.disk),
 * under a random name. The user's file name is kept only as metadata.
 */
final class ImportFiles
{
    public function store(UploadedFile $upload, User $user): StoredFile
    {
        $disk = (string) config('induction.imports.disk', 'local');
        $path = $upload->storeAs('imports', Str::ulid()->toBase32().'.xlsx', ['disk' => $disk]);
        if ($path === false) {
            throw new \RuntimeException('Could not store the uploaded file.');
        }

        return StoredFile::query()->create([
            'company_id' => $user->company_id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => mb_substr(basename($upload->getClientOriginalName()), 0, 255),
            'mime' => (string) $upload->getMimeType(),
            'size_bytes' => (int) $upload->getSize(),
            'sha256' => (string) hash_file('sha256', $upload->getRealPath()),
            'category' => FileCategory::Import,
            'uploaded_by' => $user->id,
        ]);
    }

    public function absolutePath(ImportBatch $batch): string
    {
        /** @var StoredFile $file */
        $file = $batch->file()->firstOrFail();

        return Storage::disk($file->disk)->path($file->path);
    }
}
