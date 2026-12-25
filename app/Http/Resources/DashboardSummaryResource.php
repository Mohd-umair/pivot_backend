<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\Dashboard\DashboardSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property DashboardSummary $resource */
final class DashboardSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $s = $this->resource;

        return [
            'active_employees' => $s->activeEmployees,
            'labour' => $s->labour,
            'staff' => $s->staff,
            'projects' => $s->projects,
            'by_project' => $s->byProject,
            // null = this user may not see that part, so the page leaves the card out.
            'compliance' => [
                'induction' => $s->induction,
                'induction_valid_percent' => $s->inductionValidPercent,
                'refresher_due_soon' => $s->induction['due_soon'] ?? null,
                'refresher_overdue' => $s->induction['overdue'] ?? null,
                'induction_missing' => $s->induction['missing'] ?? null,
                'certificates_expiring' => $s->certificatesExpiring,
                'certificates_expired' => $s->certificatesExpired,
                'ids_expiring' => $s->idsExpiring,
                'ids_expired' => $s->idsExpired,
            ],
        ];
    }
}
