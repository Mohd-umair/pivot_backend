<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CorrectionKind;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasWorkDate;
use App\Models\Concerns\TracksAuthor;
use App\Models\Scopes\ProjectScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * What a timekeeper settled about one person's day, and why. A changed one is
 * deleted and written again, so the old one stays on record.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property string $punch_no
 * @property int|null $employee_id
 * @property int|null $supplier_worker_id
 * @property Carbon $work_date
 * @property CorrectionKind $kind
 * @property Carbon|null $in_at
 * @property Carbon|null $out_at
 * @property string $reason
 * @property int|null $created_by
 * @property Carbon $created_at
 * @property-read Employee|null $employee
 * @property-read SupplierWorker|null $supplierWorker
 * @property-read User|null $author
 */
#[Fillable(['project_id', 'punch_no', 'employee_id', 'supplier_worker_id', 'work_date', 'kind', 'in_at', 'out_at', 'reason'])]
class AttendanceCorrection extends Model
{
    use HasPublicId, HasWorkDate, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['work_date' => 'date', 'kind' => CorrectionKind::class, 'in_at' => 'datetime', 'out_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope(ProjectScope::class)->withTrashed();
    }

    /** @return BelongsTo<SupplierWorker, $this> */
    public function supplierWorker(): BelongsTo
    {
        return $this->belongsTo(SupplierWorker::class)->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
