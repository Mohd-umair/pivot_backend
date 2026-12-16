<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ComplianceStatus;
use App\Models\Scopes\ProjectScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Read-only row of the v_employee_compliance view (active employees only),
 * scoped to the user's projects like Employee. Statuses are computed here
 * from the dates, today (Asia/Dubai) and the due_soon_days setting.
 *
 * @property int $employee_id
 * @property int|null $current_project_id
 * @property CarbonImmutable|null $last_induction_on
 * @property CarbonImmutable|null $next_refresher_due
 * @property CarbonImmutable|null $nearest_certificate_expiry
 * @property CarbonImmutable|null $nearest_id_expiry
 * @property bool $missing_hr
 * @property bool $missing_hse
 * @property bool $missing_medical
 */
#[ScopedBy(ProjectScope::class)]
class EmployeeCompliance extends Model
{
    protected $table = 'v_employee_compliance';

    protected $primaryKey = 'employee_id';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'last_induction_on' => 'immutable_date',
            'next_refresher_due' => 'immutable_date',
            'nearest_certificate_expiry' => 'immutable_date',
            'nearest_id_expiry' => 'immutable_date',
            'missing_hr' => 'boolean',
            'missing_hse' => 'boolean',
            'missing_medical' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        $readOnly = static fn () => throw new LogicException('v_employee_compliance is a read-only view.');
        static::saving($readOnly);
        static::deleting($readOnly);
    }

    public function inductionStatus(CarbonImmutable $today, int $dueSoonDays): ComplianceStatus
    {
        return ComplianceStatus::fromDueDate($this->next_refresher_due, $today, $dueSoonDays);
    }

    /** No certificates is not "missing": not every worker needs one. */
    public function certificateStatus(CarbonImmutable $today, int $dueSoonDays): ?ComplianceStatus
    {
        return $this->nearest_certificate_expiry === null
            ? null
            : ComplianceStatus::fromDueDate($this->nearest_certificate_expiry, $today, $dueSoonDays);
    }

    public function idStatus(CarbonImmutable $today, int $dueSoonDays): ComplianceStatus
    {
        return ComplianceStatus::fromDueDate($this->nearest_id_expiry, $today, $dueSoonDays);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
