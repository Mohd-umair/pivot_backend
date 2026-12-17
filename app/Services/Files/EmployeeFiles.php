<?php

declare(strict_types=1);

namespace App\Services\Files;

use App\Enums\FileCategory;
use App\Enums\IdentityDocumentType;
use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeIdentityDocument;
use App\Models\HealthRegister;
use App\Models\StoredFile;
use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attachments of an employee: photo, ID copies, certificates and the health
 * register. Bytes go to a PRIVATE disk (config induction.files.disk) under a
 * random name; the user's file name is kept only as metadata. Replaced files
 * are soft-deleted (kept for audit), never overwritten.
 */
final readonly class EmployeeFiles
{
    private const array EXTENSIONS = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'];

    public function store(UploadedFile $upload, FileCategory $category, User $user): StoredFile
    {
        $mime = (string) $upload->getMimeType(); // detected from the content, not the name
        $bytes = (string) file_get_contents($upload->getRealPath());
        self::assertContentMatches($bytes, $mime);

        if ($category === FileCategory::Photo) {
            $bytes = $this->normalisePhoto($bytes);
            $mime = 'image/jpeg';
        }

        $disk = (string) config('induction.files.disk', 'local');
        $path = sprintf('%s/%s/%s.%s', $category->value, now()->format('Y/m'), Str::lower((string) Str::ulid()), self::EXTENSIONS[$mime] ?? 'bin');
        if (! Storage::disk($disk)->put($path, $bytes)) {
            throw new \RuntimeException('Could not store the uploaded file.');
        }

        return StoredFile::query()->create([
            'company_id' => $user->company_id,
            'disk' => $disk,
            'path' => $path,
            'original_name' => self::safeName($upload->getClientOriginalName(), self::EXTENSIONS[$mime] ?? 'bin'),
            'mime' => $mime,
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'category' => $category,
            'uploaded_by' => $user->id,
        ]);
    }

    /** Point the target at the new file; the file it replaces is soft-deleted. */
    public function attach(FileAttachment $target, StoredFile $file): void
    {
        DB::transaction(function () use ($target, $file): void {
            $previous = $target->record->getAttribute($target->column);
            $target->record->forceFill([$target->column => $file->id])->save();

            if ($previous !== null && $previous !== $file->id) {
                StoredFile::query()->whereKey($previous)->first()?->delete();
            }
        });
    }

    /**
     * A passport needs both its front and back images, so a side can be
     * replaced (attach) but never removed on its own.
     */
    public function detach(FileAttachment $target, StoredFile $file): void
    {
        if ($target->record instanceof EmployeeIdentityDocument
            && $target->record->doc_type === IdentityDocumentType::Passport) {
            throw new DomainRuleViolation('Passport front and back images are required. Upload a new image to replace this one instead.');
        }

        DB::transaction(function () use ($target, $file): void {
            $target->record->forceFill([$target->column => null])->save();
            $file->delete();
        });
    }

    /**
     * The record a file is attached to. Employees are read through their
     * ProjectScope, so a file of an employee outside the user's projects has
     * no owner (and answers 404).
     */
    public function ownerOf(StoredFile $file): ?FileAttachment
    {
        $backOf = $file->category === FileCategory::IdentityDocument
            ? EmployeeIdentityDocument::query()->where('back_file_id', $file->id)->first()
            : null;

        [$record, $column] = $backOf !== null ? [$backOf, 'back_file_id'] : match ($file->category) {
            FileCategory::Photo => [Employee::query()->where('photo_file_id', $file->id)->first(), 'photo_file_id'],
            FileCategory::IdentityDocument => [EmployeeIdentityDocument::query()->where('file_id', $file->id)->first(), 'file_id'],
            FileCategory::Certificate => [EmployeeCertificate::query()->where('file_id', $file->id)->first(), 'file_id'],
            FileCategory::HealthRegister => [HealthRegister::query()->where('file_id', $file->id)->first(), 'file_id'],
            default => [null, ''],
        };

        $employee = match (true) {
            $record instanceof Employee => $record,
            $record instanceof EmployeeIdentityDocument, $record instanceof EmployeeCertificate, $record instanceof HealthRegister => $record->employee()->first(),
            default => null,
        };

        return $record === null || $employee === null ? null : new FileAttachment($file->category, $employee, $record, $column);
    }

    /** Streams the file; `inline` lets the browser preview PDFs and images. */
    public function response(StoredFile $file, bool $download): StreamedResponse
    {
        $storage = Storage::disk($file->disk);
        abort_unless($storage->exists($file->path), 404, 'The file is missing from storage.');

        return $storage->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            // A file is never a page: no scripts, no framing by other sites.
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; object-src 'self'; frame-ancestors 'self'",
        ], $download ? 'attachment' : 'inline');
    }

    /** Re-encode as a JPEG of at most photo_max_px: smaller, upright, no EXIF (GPS) left. */
    private function normalisePhoto(string $bytes): string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw ValidationException::withMessages(['file' => 'This image could not be read. Upload a JPG or PNG photo.']);
        }

        $max = max(200, (int) config('induction.files.photo_max_px', 800));
        $width = imagesx($image);
        $height = imagesy($image);
        $scale = min(1, $max / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));

        $canvas = imagecreatetruecolor($w, $h);
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255)); // transparent PNG → white
        imagecopyresampled($canvas, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 85);

        return (string) ob_get_clean();
    }

    /** Second line of defence after validation: the bytes really are a PDF / an image. */
    private static function assertContentMatches(string $bytes, string $mime): void
    {
        $ok = match ($mime) {
            'application/pdf' => str_starts_with($bytes, '%PDF-'),
            'image/jpeg', 'image/png' => @getimagesizefromstring($bytes) !== false,
            default => false,
        };
        if (! $ok) {
            throw ValidationException::withMessages(['file' => 'Upload a PDF, JPG or PNG file.']);
        }
    }

    /** A display name without paths or odd characters, with the real extension. */
    private static function safeName(string $name, string $extension): string
    {
        $base = pathinfo(basename($name), PATHINFO_FILENAME);
        $base = trim((string) preg_replace('/[^\pL\pN ._()\-]+/u', '_', $base), ' ._');

        return mb_substr($base === '' ? 'file' : $base, 0, 200).'.'.$extension;
    }
}
