<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A row that could not be imported, with the reason; downloadable as xlsx to fix and re-upload.
 *
 * @property int $row_no
 * @property string|null $column
 * @property string $message
 * @property array<string, string|null>|null $row_data
 */
#[Fillable(['import_batch_id', 'row_no', 'column', 'message', 'row_data'])]
class ImportRowError extends Model
{
    protected function casts(): array
    {
        return [
            'row_no' => 'integer',
            'row_data' => 'array',
        ];
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }
}
