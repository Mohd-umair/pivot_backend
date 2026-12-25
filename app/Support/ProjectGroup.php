<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Project;

/**
 * The picker group of a work location: a department (Head Office, Finance...)
 * or a project (a site). What an admin chose on Admin > Projects wins; without
 * a choice the rules in config/projects.php decide.
 */
final class ProjectGroup
{
    public const string DEPARTMENT = 'department';

    public const string PROJECT = 'project';

    /** @var list<string> */
    public const array ALL = [self::DEPARTMENT, self::PROJECT];

    /** @return self::DEPARTMENT|self::PROJECT */
    public static function of(Project $project): string
    {
        return self::isDepartment($project) ? self::DEPARTMENT : self::PROJECT;
    }

    private static function isDepartment(Project $project): bool
    {
        if (! $project->is_head_office && $project->kind !== null) {
            return $project->kind === self::DEPARTMENT;
        }

        $code = mb_strtoupper(trim($project->code));

        if (self::listed($code, 'projects.project_codes')) {
            return false;
        }
        if ($project->is_head_office || self::listed($code, 'projects.department_codes')) {
            return true;
        }
        if (preg_match('/^P-?\d{2,4}[A-Z]?\b/', $code) === 1) {
            return false;
        }

        /** @var list<string> $patterns */
        $patterns = config('projects.department_names', []);
        // The ERP may send double spaces.
        $name = trim(preg_replace('/\s+/u', ' ', $project->name) ?? '');

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $name) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function listed(string $code, string $key): bool
    {
        /** @var list<string> $codes */
        $codes = config($key, []);

        return in_array($code, array_map(mb_strtoupper(...), $codes), true);
    }
}
