<?php

declare(strict_types=1);

namespace App\Services\Compliance;

use App\Contracts\Settings\SettingsRepository;
use App\Enums\ComplianceStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * "Today" in the business time zone and the due-soon window from settings:
 * the two inputs every compliance status depends on. One place, so the list
 * filter, the resources and the dashboard always agree.
 */
final readonly class ComplianceWindow
{
    public function __construct(private SettingsRepository $settings) {}

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
    }

    public function dueSoonDays(): int
    {
        return $this->settings->integer('due_soon_days', 30);
    }

    public function status(?CarbonImmutable $due): ComplianceStatus
    {
        return ComplianceStatus::fromDueDate($due, $this->today(), $this->dueSoonDays());
    }

    /**
     * Restrict a query to rows whose $column date has the given status.
     * Same boundaries as ComplianceStatus::fromDueDate().
     */
    public function constrain(Builder $query, string $column, ComplianceStatus $status): void
    {
        // Half-open ranges on whole days: correct whether the driver stores a
        // DATE as "Y-m-d" (MySQL) or "Y-m-d 00:00:00" (SQLite in tests).
        [$today, $afterSoon] = $this->bounds();

        match ($status) {
            ComplianceStatus::Missing => $query->whereNull($column),
            ComplianceStatus::Overdue => $query->where($column, '<', $today),
            ComplianceStatus::DueSoon => $query->where($column, '>=', $today)->where($column, '<', $afterSoon),
            ComplianceStatus::Valid => $query->where($column, '>=', $afterSoon),
        };
    }

    /**
     * [today, first day after the due-soon window] as Y-m-d strings: a date d is
     * overdue when d < today, due soon when today <= d < afterSoon, valid when d >= afterSoon.
     *
     * @return array{0: string, 1: string}
     */
    public function bounds(): array
    {
        $today = $this->today();

        return [$today->toDateString(), $today->addDays($this->dueSoonDays() + 1)->toDateString()];
    }
}
