<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LabourCategory;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use App\Models\Scopes\ProjectScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One worker with one foreman on one day. Written in bulk by ForemanTeam.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property string $punch_no
 * @property int|null $employee_id
 * @property int|null $supplier_worker_id
 * @property Carbon $work_date
 * @property int $foreman_id
 * @property int $project_id
 * @property int|null $project_zone_id
 * @property LabourCategory $category
 * @property-read Employee|null $employee
 * @property-read SupplierWorker|null $supplierWorker
 * @property-read User $foreman
 * @property-read Project $project
 * @property-read ProjectZone|null $zone
 */
class ManpowerAllocation extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['work_date' => 'date', 'category' => LabourCategory::class];
    }

    /**
     * Without the employee list's project limit: the project of the row decides who may see it.
     *
     * @return BelongsTo<Employee, $this>
     */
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
    public function foreman(): BelongsTo
    {
        return $this->belongsTo(User::class, 'foreman_id')->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<ProjectZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(ProjectZone::class, 'project_zone_id')->withTrashed();
    }
}
