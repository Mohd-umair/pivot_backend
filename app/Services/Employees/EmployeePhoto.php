<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Models\Employee;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The employee photo as a data: URI, so a page can show it without a file URL
 * (files sit on a private disk and are never linked directly).
 */
final class EmployeePhoto
{
    private const int MAX_BYTES = 1_048_576;

    private const array MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function dataUri(Employee $employee): ?string
    {
        if ($employee->getAttribute('photo_file_id') === null) {
            return null;
        }

        $file = $employee->loadMissing('photo')->photo;
        if (! $file instanceof StoredFile || ! in_array($file->mime, self::MIME_TYPES, true) || $file->size_bytes > self::MAX_BYTES) {
            return null;
        }

        try {
            $bytes = Storage::disk($file->disk)->get($file->path);
        } catch (Throwable) {
            return null; // a missing file must not break the scan card
        }

        return $bytes === null ? null : 'data:'.$file->mime.';base64,'.base64_encode($bytes);
    }
}
