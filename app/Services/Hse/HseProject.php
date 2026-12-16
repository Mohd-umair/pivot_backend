<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;

/**
 * HSE records (inductions, PPE, violations) are filed under the project the
 * worker is on when they are recorded. A worker with no project cannot get one.
 */
final class HseProject
{
    public static function of(Employee $employee): int
    {
        return $employee->current_project_id
            ?? throw new DomainRuleViolation('Assign the employee to a project before recording HSE data.');
    }
}
