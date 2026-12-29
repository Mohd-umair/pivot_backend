<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;

/** Saves work_date as a bare day on every database, so `where('work_date', '2026-12-29')` finds it. */
trait HasWorkDate
{
    /** @return Attribute<never, string|DateTimeInterface> */
    protected function workDate(): Attribute
    {
        return Attribute::set(static fn (string|DateTimeInterface $day): string => $day instanceof DateTimeInterface ? $day->format('Y-m-d') : $day);
    }
}
