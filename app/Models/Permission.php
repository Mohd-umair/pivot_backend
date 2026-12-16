<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Mirrors config/permissions.php. Rows are written only by
 * `php artisan permissions:sync`, never from the UI.
 *
 * @property int $id
 * @property string $name
 * @property string $module
 * @property string|null $label
 * @property string|null $description
 */
class Permission extends SpatiePermission {}
