<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\SiteTransferRequest;
use App\Models\User;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;

/**
 * New transfer requests, for the bell. Saved in the same shape as an alert
 * digest, so the bell shows both the same way; a row opens the request.
 */
final class SiteTransferNotification extends Notification
{
    public const string TYPE = 'site_transfer_requests';

    public const string PATH = '/attendance/transfers';

    /** @param Collection<int, SiteTransferRequest> $requests with employee, fromProject and projects loaded */
    public function __construct(public readonly Collection $requests) {}

    /** @return list<string> */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(User $notifiable): string
    {
        return self::TYPE;
    }

    /** @return array<string, mixed> */
    public function toArray(User $notifiable): array
    {
        $total = $this->requests->count();

        return [
            'title' => $total === 1 ? '1 worker is waiting for your OK to transfer' : "{$total} workers are waiting for your OK to transfer",
            'date' => now((string) config('induction.timezone'))->toDateString(),
            'total' => $total,
            'sections' => [[
                'event' => self::TYPE,
                'title' => 'Transfer requests',
                'note' => 'They punch at another site than their current project. Click a worker to press OK or Reject.',
                'total' => $total,
                'items' => $this->requests->take(AlertDigestNotification::ITEMS_PER_SECTION)->map(static fn (SiteTransferRequest $r): array => [
                    'employee_no' => $r->employee->employee_no,
                    'full_name' => $r->employee->full_name,
                    'project' => $r->fromProject?->code,
                    'label' => 'Working at '.$r->projects->pluck('code')->join(' or '),
                    'due_on' => $r->since->toDateString(),
                    'overdue' => false,
                    'status' => $r->days === 1 ? '1 day' : "{$r->days} days",
                    'path' => self::PATH.'?search='.rawurlencode($r->employee->employee_no),
                ])->values()->all(),
            ]],
        ];
    }
}
