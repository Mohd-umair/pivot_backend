<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ImportType;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * How a file with these headings was matched last time, so the next one like
 * it is matched by itself.
 *
 * @property string $fingerprint
 * @property array<string, int|null> $mapping
 * @property array<string, array<string, string|null>>|null $choices
 */
#[Fillable(['company_id', 'type', 'fingerprint', 'mapping', 'choices'])]
class ImportLayout extends Model
{
    use SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['type' => ImportType::class, 'mapping' => 'array', 'choices' => 'array'];
    }

    /** @param array<int, string> $headers 0-based column => heading */
    public static function fingerprint(array $headers): string
    {
        $clean = array_map(fn (string $h): string => mb_strtolower(trim($h)), $headers);

        return hash('sha256', json_encode($clean, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT));
    }
}
