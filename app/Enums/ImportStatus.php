<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Life cycle of an Excel import batch. */
enum ImportStatus: string
{
    use HasValues;

    case Uploaded = 'uploaded';
    case Analysing = 'analysing';
    case Previewed = 'previewed';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
}
