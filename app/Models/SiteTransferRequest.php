<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SiteTransferStatus;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use App\Models\Scopes\ProjectScope;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A worker punches at another site: move them there? Raised by the attendance
 * update; the transfer happens only when someone presses OK.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property int $employee_id
 * @property int|null $from_project_id
 * @property int|null $to_project_id
 * @property SiteTransferStatus $status
 * @property string $device_name
 * @property int $days
 * @property Carbon $since
 * @property Carbon $last_day
 * @property Carbon $last_punch_at
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property string|null $note
 * @property bool $erp_waiting
 * @property int|null $erp_project_id
 * @property-read Employee $employee
 * @property-read Project|null $fromProject
 * @property-read Project|null $toProject
 * @property-read User|null $decidedBy
 * @property-read Collection<int, Project> $projects
 */
#[Fillable([
    'company_id', 'employee_id', 'from_project_id', 'to_project_id', 'status', 'device_name', 'days', 'since',
    'last_day', 'last_punch_at', 'decided_by', 'decided_at', 'note', 'erp_waiting', 'erp_project_id',
])]
class SiteTransferRequest extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending', 'erp_waiting' => false];

    protected function casts(): array
    {
        return [
            'status' => SiteTransferStatus::class,
            'days' => 'integer',
            'since' => 'date',
            'last_day' => 'date',
            'last_punch_at' => 'datetime',
            'decided_at' => 'datetime',
            'erp_waiting' => 'boolean',
        ];
    }

    /**
     * Without the project scope: the new site's manager must see who is
     * coming, although the worker still belongs to another project.
     *
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope(ProjectScope::class)->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function fromProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'from_project_id')->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function toProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'to_project_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsToMany<Project, $this> the site: one project, or those of a shared gate */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class, 'site_transfer_request_project')->orderBy('code');
    }
}
