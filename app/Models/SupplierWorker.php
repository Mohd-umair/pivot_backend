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

/**
 * A worker of a labour supplier, known by the number they punch with. Not an
 * employee: there is no induction, medical or PPE record behind it.
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property int $labour_supplier_id
 * @property int $project_id where they work now
 * @property string $punch_no
 * @property string $name
 * @property string|null $trade
 * @property bool $is_active false = left
 * @property-read LabourSupplier $supplier
 * @property-read Project $project
 */
#[Fillable(['company_id', 'labour_supplier_id', 'project_id', 'punch_no', 'name', 'trade', 'is_active'])]
class SupplierWorker extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** What BioTime numbers look like: digits, sometimes with letters. */
    public const string PUNCH_NO = '/^[A-Z0-9][A-Z0-9_\/-]{0,29}$/';

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }

    /** @return BelongsTo<LabourSupplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(LabourSupplier::class, 'labour_supplier_id')->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
