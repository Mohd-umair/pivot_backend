<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\TracksAuthor;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['iso2', 'name'])]
class Nationality extends Model
{
    use SoftDeletes, TracksAuthor;
}
