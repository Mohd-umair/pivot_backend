<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkShift;
use App\Models\Concerns\HasPublicId;
use App\Models\Scopes\ProjectScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One person's working day, worked out from the punches (WorkDayBuilder).
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property string $punch_no
 * @property int|null $employee_id
 * @property int|null $project_id
 * @property Carbon $work_date
 * @property WorkShift $shift
 * @property Carbon $in_at
 * @property Carbon|null $out_at
 * @property int|null $minutes
 * @property int $punches
 * @property bool $is_incomplete
 * @property-read Employee|null $employee
 * @property-read Project|null $project
 * @property-read AttendanceDevice|null $inDevice
 * @property-read AttendanceDevice|null $outDevice
 */
class AttendanceWorkDay extends Model
{
    use HasPublicId;

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'shift' => WorkShift::class,
            'in_at' => 'datetime',
            'out_at' => 'datetime',
            'minutes' => 'integer',
            'punches' => 'integer',
            'is_incomplete' => 'boolean',
        ];
    }

    /**
     * Without the employee list's project limit: who may see the row is
     * decided by the project the person worked on.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope(ProjectScope::class)->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<AttendanceDevice, $this> */
    public function inDevice(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'in_device_id')->withTrashed();
    }

    /** @return BelongsTo<AttendanceDevice, $this> */
    public function outDevice(): BelongsTo
    {
        return $this->belongsTo(AttendanceDevice::class, 'out_device_id')->withTrashed();
    }
}
