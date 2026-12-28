<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkShift;
use App\Models\Concerns\HasPublicId;
use App\Models\Scopes\ProjectScope;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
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
 * @property bool $is_incomplete by the punches alone
 * @property Carbon|null $erp_in_at the missing in, from the ERP (ErpTimeFiller)
 * @property Carbon|null $erp_out_at the missing out, from the ERP
 * @property int|null $erp_minutes null = not filled from the ERP
 * @property Carbon|null $erp_other_out_at the ERP's out when it is far from the last punch; shown, never counted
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
            'erp_in_at' => 'datetime',
            'erp_out_at' => 'datetime',
            'erp_minutes' => 'integer',
            'erp_other_out_at' => 'datetime',
        ];
    }

    public function isFilledFromErp(): bool
    {
        return $this->erp_minutes !== null;
    }

    /** No usable in and out yet, but the timekeeper's record can still arrive. */
    public function isWaitingForErp(): bool
    {
        return config('attendance.erp_times')
            && $this->is_incomplete && ! $this->isFilledFromErp()
            && $this->employee_id !== null && $this->shift === WorkShift::Day
            && $this->work_date->toDateString() >= CarbonImmutable::parse(BusinessDate::today())->subDays((int) config('attendance.erp_days'))->toDateString();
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
