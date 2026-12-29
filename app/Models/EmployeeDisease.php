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
 * A chronic or occupational disease (restricted: medical.diseases.view). Notes are
 * encrypted. The scan card shows only a "medical alert" flag, never this.
 *
 * @property int $id
 * @property string $public_id
 * @property int $employee_id
 * @property int $disease_type_id
 * @property Carbon|null $diagnosed_on
 * @property bool $is_active
 * @property string|null $notes
 * @property Carbon|null $updated_at
 * @property-read DiseaseType $diseaseType
 */
#[Fillable(['employee_id', 'disease_type_id', 'diagnosed_on', 'is_active', 'notes'])]
class EmployeeDisease extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'diagnosed_on' => 'date',
            'is_active' => 'boolean',
            'notes' => 'encrypted',
        ];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<DiseaseType, $this> */
    public function diseaseType(): BelongsTo
    {
        return $this->belongsTo(DiseaseType::class)->withTrashed();
    }

    protected function auditLogName(): string
    {
        return 'medical';
    }

    /** @return list<string> */
    protected function auditExcept(): array
    {
        return ['notes'];
    }
}
