<?php

declare(strict_types=1);

namespace App\Contracts\Dashboard;

use App\Models\User;
use App\Support\Dashboard\DashboardSummary;

interface DashboardSummaryProvider
{
    /** KPIs limited to the projects the user may see (optionally one project). */
    public function summarise(User $user, ?int $projectId = null): DashboardSummary;
}
