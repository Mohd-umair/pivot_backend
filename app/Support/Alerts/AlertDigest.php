<?php

declare(strict_types=1);

namespace App\Support\Alerts;

/**
 * One digest for one recipient: the sections (one per alert event) for one
 * project, or for all projects. Plain data, so it can be queued safely.
 *
 * @phpstan-type DigestItem array{employee_no: string, full_name: string, project: string|null, label: string, due_on: string|null, overdue: bool, status: string, url: string}
 * @phpstan-type DigestSection array{event: string, title: string, days_before: int|null, note: string, total: int, items: list<DigestItem>}
 */
final readonly class AlertDigest
{
    /**
     * @param  string  $scope  "P172C · Project name" or "All projects"
     * @param  string  $date  Y-m-d (Asia/Dubai) the digest was prepared for
     * @param  list<DigestSection>  $sections
     */
    public function __construct(
        public string $recipientName,
        public string $scope,
        public bool $allProjects,
        public string $date,
        public array $sections,
        public string $appUrl,
    ) {}

    public function total(): int
    {
        return array_sum(array_column($this->sections, 'total'));
    }

    /** @return array<string, int> event => total */
    public function counts(): array
    {
        return array_column($this->sections, 'total', 'event');
    }
}
