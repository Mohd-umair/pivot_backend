<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $public_id
 * @property string $title
 * @property bool $is_active
 * @property bool|null $show_on_chart an admin's choice for the organisation chart; null = App\Services\OrgChart\ChartPeople decides
 */
#[Fillable(['title', 'category', 'is_active', 'show_on_chart'])]
class Position extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_chart' => 'boolean'];
    }
}
