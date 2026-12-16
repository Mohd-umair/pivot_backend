<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Employee;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A new employee record exists (manual entry or import). Listeners should be queued. */
final class EmployeeCreated
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Employee $employee) {}
}
