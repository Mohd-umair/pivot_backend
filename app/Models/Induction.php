<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InductionType;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\InductionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One induction given to one employee on one project. next_refresher_due is
 * set by the app (conducted_on + settings.refresher_months), never typed in.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $project_id
 * @property InductionType $induction_type
 * @property Carbon $conducted_on
 * @property string|null $conducted_by
 * @property Carbon|null $next_refresher_due
 * @property Carbon|null $created_at
 * @property-read Project $project
 * @property-read Employee $employee
 */
#[Fillable(['employee_id', 'project_id', 'induction_type', 'conducted_on', 'conducted_by', 'next_refresher_due'])]
class Induction extends Model
{
    /** @use HasFactory<InductionFactory> */
    use AuditsChanges, HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return [
            'induction_type' => InductionType::class,
            'conducted_on' => 'date',
            'next_refresher_due' => 'date',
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

    protected function auditLogName(): string
    {
        return 'hse';
    }
}
