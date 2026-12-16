<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A worker involved in an incident, with their injury and lost days.
 *
 * @property int $id
 * @property int $incident_id
 * @property int $employee_id
 * @property int|null $injury_type_id
 * @property int $lost_days
 * @property-read Employee|null $employee
 * @property-read InjuryType|null $injuryType
 */
#[Fillable(['incident_id', 'employee_id', 'injury_type_id', 'lost_days'])]
class IncidentEmployee extends Model
{
    use AuditsChanges, SoftDeletes, TracksAuthor;

    protected $table = 'incident_employees';

    /** @var array<string, mixed> */
    protected $attributes = ['lost_days' => 0, 'injury_type_id' => null];

    protected function casts(): array
    {
        return ['lost_days' => 'integer'];
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<InjuryType, $this> */
    public function injuryType(): BelongsTo
    {
        return $this->belongsTo(InjuryType::class)->withTrashed();
    }

    protected function auditLogName(): string
    {
        return 'hse';
    }
}
