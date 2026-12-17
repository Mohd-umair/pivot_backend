<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

/**
 * The code-defined list of permissions (config/permissions.php).
 */
interface PermissionCatalog
{
    public function guard(): string;

    public function has(string $permission): bool;

    /** True for system-wide permissions that only count when granted company-wide. */
    public function requiresCompanyWide(string $permission): bool;

    /** @return list<string> */
    public function keys(): array;

    /**
     * The permission itself plus every permission it includes (catalog
     * `includes`, followed transitively), e.g. hse.edit -> [hse.edit, hse.view].
     *
     * @return list<string>
     */
    public function expand(string $permission): array;

    /**
     * @return list<array{module: string, label: string, company_wide_only: bool, permissions: list<array{key: string, label: string, description: string}>}>
     */
    public function grouped(): array;
}
