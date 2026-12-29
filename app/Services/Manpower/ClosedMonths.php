<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Exceptions\DomainRuleViolation;
use App\Models\ManpowerMonth;
use App\Models\Project;
use Carbon\CarbonImmutable;

/** Months a site confirmed: nothing in them can be changed until the month is opened again. */
final readonly class ClosedMonths
{
    public const string MESSAGE = 'This month is confirmed, so it cannot be changed. The person who confirms months can open it again under Monthly record.';

    /** @param string $date a day or a month (2026-12) */
    public function has(int $projectId, string $date): bool
    {
        return ManpowerMonth::query()->where('project_id', $projectId)->where('month', substr($date, 0, 7))->whereNull('reopened_at')->exists();
    }

    /** Inside a transaction: waits for someone who is confirming or changing the month right now. */
    public function check(int $projectId, string $date): void
    {
        Project::query()->withTrashed()->whereKey($projectId)->lockForUpdate()->first(['id']);
        if ($this->has($projectId, $date)) {
            throw new DomainRuleViolation(self::MESSAGE);
        }
    }

    /** @return list<string> every day of the closed months from this day on */
    public function dates(int $projectId, string $from): array
    {
        $dates = [];
        foreach (ManpowerMonth::query()->where('project_id', $projectId)->where('month', '>=', substr($from, 0, 7))->whereNull('reopened_at')->pluck('month') as $month) {
            $first = CarbonImmutable::parse("{$month}-01");
            for ($d = 0; $d < $first->daysInMonth; $d++) {
                $dates[] = $first->addDays($d)->toDateString();
            }
        }

        return $dates;
    }
}
