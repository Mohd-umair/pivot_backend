<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

/**
 * The code-defined list of permissions (config/permissions.php).
 *
 * `needs` is a hint for whoever edits a role: the page does not work without
 * those permissions, but nothing is granted by it.
 *
 * @phpstan-type FeatureEntry array{key: string, label: string, description: string}
 * @phpstan-type PermissionEntry array{key: string, label: string, description: string, feature: string, action: string, action_label: string, includes: list<string>, needs: list<string>, company_wide_only: bool, sensitive: bool, when_off: string|null}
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
     * The permission itself plus every permission it includes (the view of its
     * feature and the catalog's `includes`, followed transitively), e.g.
     * qr.tags.add -> [qr.tags.add, qr.tags.view].
     *
     * @return list<string>
     */
    public function expand(string $permission): array;

    /**
     * @return list<array{module: string, label: string, company_wide_only: bool, sensitive: string|null, features: list<FeatureEntry>, permissions: list<PermissionEntry>}>
     */
    public function grouped(): array;
}
