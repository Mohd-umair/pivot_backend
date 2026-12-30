<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SectionColour;
use App\Enums\SectionRow;
use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A coloured block of the organisation chart, for example "Engineering".
 *
 * @property int $id
 * @property string $public_id
 * @property int $project_id
 * @property string $name
 * @property SectionColour $colour
 * @property SectionRow $chart_row above or below the towers ("row" alone is a reserved word in MySQL)
 * @property int $sort_order
 * @property-read Project $project
 */
#[Fillable(['project_id', 'name', 'colour', 'chart_row', 'sort_order'])]
class OrgChartSection extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['sort_order' => 0, 'chart_row' => 'above'];

    protected function casts(): array
    {
        return ['colour' => SectionColour::class, 'chart_row' => SectionRow::class, 'sort_order' => 'integer'];
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
