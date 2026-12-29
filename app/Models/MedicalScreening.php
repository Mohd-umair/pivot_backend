<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScreeningResult;
use App\Enums\ScreeningType;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Database\Factories\MedicalScreeningFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A medical screening (restricted: medical.screenings.view). Observations are encrypted
 * at rest and never copied into the activity log.
 *
 * @property int $id
 * @property string $public_id
 * @property int $employee_id
 * @property int $project_id
 * @property ScreeningType $screening_type
 * @property Carbon $screened_on
 * @property ScreeningResult $result
 * @property string|null $observations
 * @property string|null $screened_by
 * @property Carbon|null $updated_at
 * @property-read Project|null $project
 */
#[Fillable(['employee_id', 'project_id', 'screening_type', 'screened_on', 'result', 'observations', 'screened_by'])]
class MedicalScreening extends Model
{
    /** @use HasFactory<MedicalScreeningFactory> */
    use AuditsChanges, HasFactory, HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return [
            'screening_type' => ScreeningType::class,
            'result' => ScreeningResult::class,
            'screened_on' => 'date',
            'observations' => 'encrypted',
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
        return 'medical';
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['observations'];
    }
}
