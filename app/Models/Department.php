<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['name', 'is_active'])]
class Department extends Model
{
    use HasPublicId, SoftDeletes, TracksAuthor;

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
