<?php

declare(strict_types=1);

namespace App\Contracts\Settings;

/**
 * Business settings stored in the database (refresher_months, due_soon_days...).
 * Code reads them here instead of hard-coding numbers.
 */
interface SettingsRepository
{
    public function get(string $key, mixed $default = null): mixed;

    public function integer(string $key, int $default): int;

    public function set(string $key, mixed $value, ?int $updatedBy = null): void;

    /** @return array<string, mixed> */
    public function all(): array;
}
