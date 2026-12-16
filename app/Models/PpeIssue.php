<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PpeIssueType;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A PPE hand-over (new or transferred) with its items.
 *
 * @property int $id
 * @property int $employee_id
 * @property int $project_id
 * @property PpeIssueType $issue_type
 * @property Carbon $issued_on
 * @property-read Project $project
 * @property-read Collection<int, PpeIssueItem> $items
 */
#[Fillable(['employee_id', 'project_id', 'issue_type', 'issued_on'])]
class PpeIssue extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return [
            'issue_type' => PpeIssueType::class,
            'issued_on' => 'date',
        ];
    }

    /** @return HasMany<PpeIssueItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PpeIssueItem::class);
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
