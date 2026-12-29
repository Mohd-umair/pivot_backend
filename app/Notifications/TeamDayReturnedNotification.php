<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\TeamDay;
use App\Models\User;
use Illuminate\Notifications\Notification;

/** For the foreman's bell: the engineer sent a day back. Same shape as an alert digest. */
final class TeamDayReturnedNotification extends Notification
{
    public const string TYPE = 'team_day_returned';

    /** @param TeamDay $day with project and reviewer loaded */
    public function __construct(public readonly TeamDay $day) {}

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
        $date = $this->day->work_date->toDateString();

        return [
            'title' => 'Your team was sent back to you',
            'date' => now((string) config('induction.timezone'))->toDateString(),
            'total' => 1,
            'sections' => [[
                'event' => self::TYPE,
                'title' => 'Sent back',
                'note' => 'Change what is asked, then send the day again.',
                'total' => 1,
                'items' => [[
                    'employee_no' => $this->day->project->code,
                    'full_name' => 'My team',
                    'project' => null,
                    'label' => (string) $this->day->note,
                    'due_on' => $date,
                    'overdue' => false,
                    'status' => 'Sent back by '.($this->day->reviewer->name ?? 'the engineer'),
                    'path' => '/manpower/team?project='.$this->day->project->public_id.'&date='.$date,
                ]],
            ]],
        ];
    }
}
