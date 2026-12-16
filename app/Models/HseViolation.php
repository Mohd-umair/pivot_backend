<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WarningLevel;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An HSE violation. The "number of violations" is a COUNT query, never a stored number.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $project_id
 * @property int $violation_type_id
 * @property Carbon $occurred_on
 * @property WarningLevel $warning_level
 * @property string|null $description
 * @property string|null $action_taken
 * @property string|null $reported_by
 * @property-read ViolationType $violationType
 * @property-read Project $project
 */
#[Fillable(['employee_id', 'project_id', 'violation_type_id', 'occurred_on', 'warning_level', 'description', 'action_taken', 'reported_by'])]
class HseViolation extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return [
            'occurred_on' => 'date',
            'warning_level' => WarningLevel::class,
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

    /** @return BelongsTo<ViolationType, $this> */
    public function violationType(): BelongsTo
    {
        return $this->belongsTo(ViolationType::class)->withTrashed();
    }

    protected function auditLogName(): string
    {
        return 'hse';
    }
}
