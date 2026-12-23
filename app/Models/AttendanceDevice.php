<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A BioTime punch device and the project(s) it stands on.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property string $serial
 * @property string|null $name
 * @property string|null $area
 * @property bool $is_counted
 * @property string|null $checked_name
 * @property bool $clock_wrong
 * @property Carbon|null $last_punch_at
 * @property-read Collection<int, Project> $projects
 */
#[Fillable(['company_id', 'serial', 'name', 'area', 'is_counted', 'checked_name', 'clock_wrong', 'last_punch_at'])]
class AttendanceDevice extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return [
            'is_counted' => 'boolean',
            'clock_wrong' => 'boolean',
            'last_punch_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Project, $this> */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'attendance_device_project')->orderBy('code');
    }

    /** BioTime renamed it after its projects were set: it may stand on another site now. */
    public function nameChanged(): bool
    {
        return $this->checked_name !== null && $this->checked_name !== $this->name;
    }
}
