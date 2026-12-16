<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Models\Employee;
use App\Models\SensitiveAccessLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class DatabaseSensitiveAccessLogger implements SensitiveAccessLogger
{
    public function record(
        SensitiveAction $action,
        ?User $user,
        ?Employee $employee = null,
        ?Request $request = null,
        array $context = [],
    ): void {
        SensitiveAccessLog::query()->create([
            'user_id' => $user?->id,
            'employee_id' => $employee?->id,
            'action' => $action,
            'ip_address' => $request?->ip(),
            'user_agent' => $request !== null ? Str::limit((string) $request->userAgent(), 490) : null,
            'context' => $context === [] ? null : $context,
        ]);
    }
}
