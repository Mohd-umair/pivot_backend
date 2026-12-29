<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasValues;

/** Events an alert rule can watch. */
enum AlertEvent: string
{
    use HasValues;

    case RefresherDue = 'refresher_due';
    case RefresherOverdue = 'refresher_overdue';
    case CertificateExpiry = 'certificate_expiry';
    case IdExpiry = 'id_expiry';
    case PpeExpiry = 'ppe_expiry';

    public function label(): string
    {
        return match ($this) {
            self::RefresherDue => 'Induction refresher due',
            self::RefresherOverdue => 'Induction refresher overdue',
            self::CertificateExpiry => 'Certificates expiring or expired',
            self::IdExpiry => 'IDs expiring or expired',
            self::PpeExpiry => 'PPE expiring or expired',
        };
    }

    /** One line under the section title of the digest. */
    public function note(int $daysBefore): string
    {
        return match ($this) {
            self::RefresherDue => "Refresher due within the next {$daysBefore} days.",
            self::RefresherOverdue => 'Refresher date already passed.',
            self::CertificateExpiry, self::IdExpiry, self::PpeExpiry => "Expiring within the next {$daysBefore} days, or already expired.",
        };
    }

    /** Whether days_before is used (overdue items are listed however long ago they fell due). */
    public function usesDaysBefore(): bool
    {
        return $this !== self::RefresherOverdue;
    }

    /**
     * A recipient gets this event only for workers on whose project they hold
     * one of these: an alert never tells more than the app would show them.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::RefresherDue, self::RefresherOverdue => ['safety.inductions.view'],
            self::CertificateExpiry => ['safety.certificates.view'],
            self::IdExpiry => ['employees.documents.reveal', 'employees.documents.edit'],
            self::PpeExpiry => ['ppe.reports.view', 'ppe.given.view', 'safety.worker-ppe.view'],
        };
    }

    /** The section of the employee profile the digest links to (?section=), if any. */
    public function profileSection(): ?string
    {
        return $this === self::PpeExpiry ? 'ppe' : null;
    }
}
