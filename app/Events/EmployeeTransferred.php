<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Employee;
use App\Models\EmployeeAssignment;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An employee moved to another project (a transfer induction is due there).
 * Listeners should be queued.
 */
final class EmployeeTransferred
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Employee $employee,
        public readonly ?EmployeeAssignment $from,
        public readonly EmployeeAssignment $to,
    ) {}
}
