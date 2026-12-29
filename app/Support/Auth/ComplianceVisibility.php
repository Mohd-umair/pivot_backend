<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * Which compliance figures a user may see, and on which projects (null = all
 * projects, [] = none). Every place that shows them for a list of employees
 * (list, profile, number cards, Excel) asks here, so none of them shows what
 * the page itself would hide.
 */
final readonly class ComplianceVisibility
{
    /**
     * @param  list<int>|null  $inductions
     * @param  list<int>|null  $certificates
     * @param  list<int>|null  $documents
     * @param  list<int>|null  $medical
     */
    private function __construct(
        public ?array $inductions,
        public ?array $certificates,
        public ?array $documents,
        public ?array $medical,
    ) {}

    /** For the scan card, which has its own permission (qr.tags.scan). */
    public static function everything(): self
    {
        return new self(null, null, null, null);
    }

    public static function for(EffectivePermissions $permissions): self
    {
        return new self(
            $permissions->projectIdsWith('safety.inductions.view'),
            $permissions->projectIdsWith('safety.certificates.view'),
            $permissions->projectIdsWith('employees.documents.view'),
            $permissions->projectIdsWithAny('medical.screenings.view', 'medical.summary.view'),
        );
    }

    /**
     * An employee without a project is covered only by "all projects".
     *
     * @param  list<int>|null  $projectIds
     */
    public static function covers(?array $projectIds, ?int $projectId): bool
    {
        return $projectIds === null || ($projectId !== null && in_array($projectId, $projectIds, true));
    }
}
