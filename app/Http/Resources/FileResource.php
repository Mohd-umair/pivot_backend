<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\StoredFile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * File metadata. Never a URL to the bytes: the client downloads through
 * GET /api/v1/files/{id}, which checks permissions and logs the download.
 *
 * @property StoredFile $resource
 */
final class FileResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return self::brief($this->resource) ?? [];
    }

    /** @return array{id: string, name: string, mime: string, size_bytes: int, category: string, uploaded_at: string|null}|null */
    public static function brief(?StoredFile $file): ?array
    {
        return $file === null ? null : [
            'id' => $file->public_id,
            'name' => $file->original_name,
            'mime' => $file->mime,
            'size_bytes' => $file->size_bytes,
            'category' => $file->category->value,
            'uploaded_at' => $file->created_at?->toIso8601String(),
        ];
    }
}
