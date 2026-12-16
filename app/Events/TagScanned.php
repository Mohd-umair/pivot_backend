<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\HelmetTag;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A valid helmet tag was scanned. $result is 'full' (emergency card shown to
 * a permitted user) or 'limited' (anonymous or not permitted). Invalid codes
 * fire nothing; they are only written to sensitive_access_logs.
 */
final class TagScanned
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly HelmetTag $tag,
        public readonly ?User $user,
        public readonly string $result,
    ) {}
}
