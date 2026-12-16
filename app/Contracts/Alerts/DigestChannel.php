<?php

declare(strict_types=1);

namespace App\Contracts\Alerts;

use App\Enums\AlertChannel;
use App\Models\User;
use App\Support\Alerts\AlertDigest;

/**
 * A way to deliver an alert digest. Email is the only one today; WhatsApp,
 * SMS or Teams are new implementations registered in DomainServiceProvider
 * plus a case in the AlertChannel enum, with no change to AlertService.
 */
interface DigestChannel
{
    public function channel(): AlertChannel;

    /** Whether this recipient can be reached on this channel (e.g. has a phone number). */
    public function canReach(User $recipient): bool;

    /** Hand the digest over for delivery; implementations should queue, not block. */
    public function send(User $recipient, AlertDigest $digest): void;
}
