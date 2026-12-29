<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Auth\PermissionResolver;
use App\Models\SiteTransferRequest;
use App\Models\User;
use App\Notifications\SiteTransferNotification;
use Illuminate\Database\Eloquent\Collection;

/**
 * Tells the people who can press OK about new requests, one bell alert per
 * person and update. The new site's own approvers are told; company-wide
 * approvers only about sites that have nobody of their own.
 */
final readonly class SiteTransferNotifier
{
    public const string PERMISSION = 'attendance.transfer-requests.approve';

    public function __construct(private PermissionResolver $permissions) {}

    /** @param Collection<int, SiteTransferRequest> $requests */
    public function notify(int $companyId, Collection $requests): void
    {
        if ($requests->isEmpty()) {
            return;
        }
        $requests->load(['employee', 'fromProject', 'projects']);

        $company = $site = [];
        foreach (User::query()->where('company_id', $companyId)->where('is_active', true)->get() as $user) {
            $ids = $this->permissions->for($user)->projectIdsWith(self::PERMISSION);
            if ($ids === null) {
                $company[] = $user;
            } elseif ($ids !== []) {
                $site[] = [$user, $ids];
            }
        }

        $covered = [];
        foreach ($site as [$user, $ids]) {
            $own = $requests->filter(static fn (SiteTransferRequest $r): bool => array_intersect($r->projects->modelKeys(), $ids) !== []);
            if ($own->isNotEmpty()) {
                $user->notify(new SiteTransferNotification($own));
                $covered = [...$covered, ...$own->modelKeys()];
            }
        }

        $rest = $requests->except($covered);
        if ($rest->isNotEmpty()) {
            foreach ($company as $user) {
                $user->notify(new SiteTransferNotification($rest));
            }
        }
    }
}
