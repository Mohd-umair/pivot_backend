<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A business rule was broken (e.g. deleting the Super Admin role).
 * Rendered as HTTP 422 with a safe, user-facing message.
 */
final class DomainRuleViolation extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
