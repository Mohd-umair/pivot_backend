<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\User;
use App\Support\Alerts\AlertDigest;
use Illuminate\Notifications\Notification;

/**
 * A daily alert digest kept in the notifications table, for the bell in the
 * app. Stores a short copy (the first few rows of each section, with app
 * paths instead of full links) so one row stays small; the full lists live
 * on the app's own pages.
 */
final class AlertDigestNotification extends Notification
{
    public const string TYPE = 'alert_digest';

    public const int ITEMS_PER_SECTION = 10;

    public function __construct(public readonly AlertDigest $digest) {}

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
        $digest = $this->digest;
        $appUrl = rtrim($digest->appUrl, '/');

        return [
            'title' => 'Alerts for '.$digest->scope,
            'scope' => $digest->scope,
            'all_projects' => $digest->allProjects,
            'date' => $digest->date,
            'total' => $digest->total(),
            'sections' => array_map(fn (array $section): array => [
                'event' => $section['event'],
                'title' => $section['title'],
                'note' => $section['note'],
                'total' => $section['total'],
                'items' => array_map(fn (array $item): array => [
                    'employee_no' => $item['employee_no'],
                    'full_name' => $item['full_name'],
                    'project' => $item['project'],
                    'label' => $item['label'],
                    'due_on' => $item['due_on'],
                    'overdue' => $item['overdue'],
                    'status' => $item['status'],
                    'path' => str_starts_with($item['url'], $appUrl) ? (substr($item['url'], strlen($appUrl)) ?: '/') : $item['url'],
                ], array_slice($section['items'], 0, self::ITEMS_PER_SECTION)),
            ], $digest->sections),
        ];
    }
}
