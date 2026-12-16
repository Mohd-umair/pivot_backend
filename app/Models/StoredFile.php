<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\FileCategory;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\StoredFileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An uploaded file (table `files`). The bytes sit on a PRIVATE disk; disk and
 * path never leave the server. Downloads go through a permission-checked
 * endpoint that writes sensitive_access_logs.
 *
 * Named StoredFile to avoid clashing with the File facade / SplFileInfo.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 * @property FileCategory $category
 * @property int|null $uploaded_by
 * @property Carbon|null $created_at
 */
#[Fillable(['company_id', 'disk', 'path', 'original_name', 'mime', 'size_bytes', 'sha256', 'category', 'uploaded_by'])]
#[Hidden(['id', 'disk', 'path', 'company_id'])]
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    protected $table = 'files';

    protected function casts(): array
    {
        return [
            'category' => FileCategory::class,
            'size_bytes' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
