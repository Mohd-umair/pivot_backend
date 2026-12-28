<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AuditsChanges;
use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * A company that supplies labour. Added the first time its name is typed for a
 * supplier worker. Not a subcontractor (App\Models\Subcontractor).
 *
 * @property int $id
 * @property string $public_id
 * @property int $company_id
 * @property string $name
 */
#[Fillable(['company_id', 'name'])]
class LabourSupplier extends Model
{
    use AuditsChanges, HasPublicId, SoftDeletes, TracksAuthor;

    protected function auditLogName(): string
    {
        return 'lookups';
    }

    /** The supplier with this name (any case), restored or added when needed. */
    public static function named(int $companyId, string $name): self
    {
        $name = Str::squish($name);
        $found = self::withTrashed()->where('company_id', $companyId)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($found === null) {
            return self::query()->create(['company_id' => $companyId, 'name' => $name]);
        }
        if ($found->trashed()) {
            $found->restore();
        }

        return $found;
    }
}
