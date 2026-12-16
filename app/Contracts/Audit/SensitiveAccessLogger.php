<?php

declare(strict_types=1);

namespace App\Contracts\Audit;

use App\Enums\SensitiveAction;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Records every read of sensitive data, QR scan, export and file download.
 */
interface SensitiveAccessLogger
{
    /** @param array<string, mixed> $context */
    public function record(
        SensitiveAction $action,
        ?User $user,
        ?Employee $employee = null,
        ?Request $request = null,
        array $context = [],
    ): void;
}
