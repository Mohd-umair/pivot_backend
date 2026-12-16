<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Transfer history: one open row (end_date NULL) per employee.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $project_id
 * @property Carbon $start_date
 * @property Carbon|null $end_date
 * @property string|null $transfer_reason
 */
#[Fillable(['employee_id', 'project_id', 'start_date', 'end_date', 'transfer_reason'])]
class EmployeeAssignment extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['end_date' => null, 'transfer_reason' => null];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function isOpen(): bool
    {
        return $this->end_date === null;
    }

    protected function auditLogName(): string
    {
        return 'employees';
    }
}
