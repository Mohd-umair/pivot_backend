<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Key/value business setting (refresher_months, due_soon_days, ...).
 * Read through App\Contracts\Settings\SettingsRepository, never directly.
 *
 * @property string $key
 * @property mixed $value
 */
#[Fillable(['key', 'value', 'description', 'updated_by'])]
class Setting extends Model
{
    use SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
