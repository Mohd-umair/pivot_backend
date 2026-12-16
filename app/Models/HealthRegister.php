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
 * The employee's health register (one each); the paper copy stays with the male nurse.
 *
 * @property int $id
 * @property string $public_id
 * @property int $employee_id
 * @property Carbon $opened_on
 * @property string|null $kept_by
 * @property int|null $file_id
 * @property Carbon|null $updated_at
 * @property-read StoredFile|null $file
 */
#[Fillable(['employee_id', 'opened_on', 'kept_by', 'file_id'])]
class HealthRegister extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['opened_on' => 'date'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<StoredFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'file_id');
    }

    protected function auditLogName(): string
    {
        return 'medical';
    }
}
