<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Services\Auth\PermissionSynchronizer;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(PermissionSynchronizer $synchronizer): void
    {
        $synchronizer->sync();
    }
}
