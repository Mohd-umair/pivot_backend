<?php

declare(strict_types=1);

namespace App\Mail;

use App\Support\Alerts\AlertDigest;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The daily compliance digest (Markdown mail, sent by the queue worker).
 * Holds names, employee numbers and due dates only: no ID numbers, no
 * medical data, and each line links into the app, where access is checked.
 */
final class ComplianceDigestMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly AlertDigest $digest) {}

    public function envelope(): Envelope
    {
        $date = CarbonImmutable::parse($this->digest->date)->format('d-M-Y');

        return new Envelope(
            subject: "Compliance alerts {$date}: {$this->digest->total()} items ({$this->digest->scope})",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.alerts.digest',
            with: [
                'digest' => $this->digest,
                'date' => CarbonImmutable::parse($this->digest->date)->format('d-M-Y'),
                'cell' => self::cell(...),
                'day' => static fn (?string $d): string => $d === null ? '' : CarbonImmutable::parse($d)->format('d-M-Y'),
            ],
        );
    }

    /**
     * Text inside a Markdown table cell: strip line breaks and escape the
     * characters Markdown would act on, so a name can never become a link,
     * emphasis or a new column. Blade's {{ }} then escapes HTML.
     */
    public static function cell(?string $text): string
    {
        $flat = trim(preg_replace('/\s+/', ' ', (string) $text) ?? '');

        return addcslashes($flat, '\\`*_{}[]()<>#!|~');
    }
}
