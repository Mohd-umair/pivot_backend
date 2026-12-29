<?php

declare(strict_types=1);

namespace App\Support\Auth;

/**
 * Immutable snapshot of a user's permissions:
 *  - companyWide: granted on ALL projects (assignment with project NULL)
 *  - byProject:   granted on specific projects only, keyed by project id
 *
 * Serialises to a plain array so it can be cached safely (no objects in cache).
 *
 * @phpstan-type ProjectInfo array{id: int, public_id: string, code: string, name: string}
 * @phpstan-type Snapshot array{company_wide: list<string>, by_project: array<int, list<string>>, projects: array<int, ProjectInfo>}
 */
final readonly class EffectivePermissions
{
    /**
     * @param  list<string>  $companyWide
     * @param  array<int, list<string>>  $byProject
     * @param  array<int, ProjectInfo>  $projects  info for the project ids in $byProject
     */
    public function __construct(
        public array $companyWide = [],
        public array $byProject = [],
        public array $projects = [],
    ) {}

    public static function none(): self
    {
        return new self;
    }

    /**
     * With a project id: may the user do this on that project?
     * Without: may the user do this anywhere (used for menus and company-level actions).
     */
    public function has(string $permission, ?int $projectId = null): bool
    {
        if (in_array($permission, $this->companyWide, true)) {
            return true;
        }

        if ($projectId !== null) {
            return in_array($permission, $this->byProject[$projectId] ?? [], true);
        }

        foreach ($this->byProject as $permissions) {
            if (in_array($permission, $permissions, true)) {
                return true;
            }
        }

        return false;
    }

    /** Company-wide grant only (for actions that span all projects, e.g. admin screens). */
    public function hasCompanyWide(string $permission): bool
    {
        return in_array($permission, $this->companyWide, true);
    }

    /**
     * Project ids where the permission applies; null means ALL projects.
     *
     * @return list<int>|null
     */
    public function projectIdsWith(string $permission): ?array
    {
        if (in_array($permission, $this->companyWide, true)) {
            return null;
        }

        $ids = [];
        foreach ($this->byProject as $projectId => $permissions) {
            if (in_array($permission, $permissions, true)) {
                $ids[] = $projectId;
            }
        }

        return $ids;
    }

    /**
     * Project ids where at least one of the permissions applies; null means ALL projects.
     *
     * @return list<int>|null
     */
    public function projectIdsWithAny(string ...$permissions): ?array
    {
        $ids = [];
        foreach ($permissions as $permission) {
            $some = $this->projectIdsWith($permission);
            if ($some === null) {
                return null;
            }
            $ids = [...$ids, ...$some];
        }

        return array_values(array_unique($ids));
    }

    /**
     * Same as projectIdsWithAny(), narrowed to one project when $projectId is
     * given: [$projectId] when a permission applies there, [] when none does.
     *
     * @return list<int>|null null = ALL projects
     */
    public function projectIdsWithin(?int $projectId, string ...$permissions): ?array
    {
        if ($projectId === null) {
            return $this->projectIdsWithAny(...$permissions);
        }

        foreach ($permissions as $permission) {
            if ($this->has($permission, $projectId)) {
                return [$projectId];
            }
        }

        return [];
    }

    /**
     * Every permission that counts for a record of this project (null = a
     * record on no project: company-wide grants only).
     *
     * @return list<string>
     */
    public function on(?int $projectId): array
    {
        $own = $projectId === null ? [] : ($this->byProject[$projectId] ?? []);

        return array_values(array_unique([...$this->companyWide, ...$own]));
    }

    /** @return list<string> every permission the user holds anywhere */
    public function all(): array
    {
        $all = $this->companyWide;
        foreach ($this->byProject as $permissions) {
            $all = [...$all, ...$permissions];
        }
        $all = array_values(array_unique($all));
        sort($all);

        return $all;
    }

    /** @return Snapshot */
    public function toArray(): array
    {
        return [
            'company_wide' => $this->companyWide,
            'by_project' => $this->byProject,
            'projects' => $this->projects,
        ];
    }

    /** @param Snapshot $data */
    public static function fromArray(array $data): self
    {
        return new self($data['company_wide'], $data['by_project'], $data['projects']);
    }
}
