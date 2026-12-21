<?php

declare(strict_types=1);

namespace App\Services\Alerts;

use App\Contracts\Alerts\DigestChannel;
use App\Enums\AlertChannel;
use App\Models\User;
use App\Notifications\AlertDigestNotification;
use App\Support\Alerts\AlertDigest;

/**
 * In the app: the digest is saved in the notifications table (one small row
 * per digest), where the bell reads it. Saving a row is quick, so it is not
 * queued.
 */
final readonly class InAppDigestChannel implements DigestChannel
{
    public function channel(): AlertChannel
    {
        return AlertChannel::InApp;
    }

    public function canReach(User $recipient): bool
    {
        return (bool) $recipient->is_active;
    }

    public function send(User $recipient, AlertDigest $digest): void
    {
        $recipient->notify(new AlertDigestNotification($digest));
    }
}
