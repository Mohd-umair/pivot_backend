<?php

declare(strict_types=1);

namespace App\Services\Alerts;

use App\Contracts\Alerts\DigestChannel;
use App\Enums\AlertChannel;
use App\Mail\ComplianceDigestMail;
use App\Models\User;
use App\Support\Alerts\AlertDigest;
use Illuminate\Contracts\Mail\Mailer;

/** Email: a queued Markdown mail, sent by the queue worker. */
final readonly class MailDigestChannel implements DigestChannel
{
    public function __construct(private Mailer $mailer) {}

    public function channel(): AlertChannel
    {
        return AlertChannel::Mail;
    }

    public function canReach(User $recipient): bool
    {
        return filter_var($recipient->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function send(User $recipient, AlertDigest $digest): void
    {
        $this->mailer->to($recipient)->queue(new ComplianceDigestMail($digest));
    }
}
