<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One uploaded Excel file and the outcome of importing it.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property int $file_id
 * @property ImportType $type
 * @property ImportStatus $status
 * @property int $total_rows
 * @property int $ok_rows
 * @property int $failed_rows
 * @property array<string, mixed>|null $summary
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property-read StoredFile|null $file
 */
#[Fillable(['company_id', 'file_id', 'type', 'status', 'total_rows', 'ok_rows', 'failed_rows', 'summary', 'started_at', 'finished_at'])]
class ImportBatch extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'uploaded',
        'total_rows' => 0,
        'ok_rows' => 0,
        'failed_rows' => 0,
        'summary' => null,
        'started_at' => null,
        'finished_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'type' => ImportType::class,
            'status' => ImportStatus::class,
            'total_rows' => 'integer',
            'ok_rows' => 'integer',
            'failed_rows' => 'integer',
            'summary' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    /** @return HasMany<ImportRowError, $this> */
    public function rowErrors(): HasMany
    {
        return $this->hasMany(ImportRowError::class);
    }
}
