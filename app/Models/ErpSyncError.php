<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An ERP row (or one value of it) a sync could not save. ID numbers are never
 * written here.
 *
 * @property int $erp_sync_run_id
 * @property string|null $employee_no
 * @property string|null $field
 * @property string $message
 * @property bool $row_skipped false = the employee was saved without this value
 */
#[Fillable(['erp_sync_run_id', 'employee_no', 'field', 'message', 'row_skipped'])]
class ErpSyncError extends Model
{
    protected function casts(): array
    {
        return ['row_skipped' => 'boolean'];
    }

    /** @return BelongsTo<ErpSyncRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(ErpSyncRun::class, 'erp_sync_run_id');
    }
}
