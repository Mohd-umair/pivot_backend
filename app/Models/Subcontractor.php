<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A subcontractor company whose workers get PPE on site. Added the first time
 * its name is typed when giving PPE (see PpeIssueService::issueToSubcontractor).
 *
 * @property string $name
 * @property bool $is_active
 */
#[Fillable(['name', 'is_active'])]
class Subcontractor extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    /** @var array<string, mixed> */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** The company with this name (any case), restored or added when needed. */
    public static function named(string $name): self
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        $found = self::withTrashed()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($found === null) {
            return self::query()->create(['name' => $name]);
        }
        if ($found->trashed()) {
            $found->restore();
        }

        return $found;
    }

    protected function auditLogName(): string
    {
        return 'lookups';
    }
}
