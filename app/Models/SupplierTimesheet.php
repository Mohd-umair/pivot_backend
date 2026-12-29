<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * The hours of a month a labour supplier wrote for its workers, as uploaded.
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property string $month 2026-12
 * @property int $labour_supplier_id
 * @property string $file_name
 * @property list<array{punch_no: string, name: string, days: array<int, int>}> $workers minutes by day of the month
 * @property-read LabourSupplier $supplier
 * @property Carbon $created_at
 * @property-read User|null $author
 */
#[Fillable(['project_id', 'labour_supplier_id', 'month', 'file_name', 'workers'])]
class SupplierTimesheet extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected $table = 'manpower_supplier_timesheets';

    protected function casts(): array
    {
        return ['workers' => 'array'];
    }

    /** @return BelongsTo<LabourSupplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(LabourSupplier::class, 'labour_supplier_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
