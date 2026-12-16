<?php

declare(strict_types=1);

namespace App\Http\Resources\Employees;

use App\Models\EmployeeCompliance;
use App\Services\Compliance\ComplianceWindow;

/** Compliance block shared by the list row and the profile. */
final class ComplianceSummary
{
    /** @return array<string, mixed>|null */
    public static function of(?EmployeeCompliance $row): ?array
    {
        if ($row === null) {
            return null; // not active: no compliance tracking
        }

        $window = app(ComplianceWindow::class);
        $today = $window->today();
        $days = $window->dueSoonDays();

        return [
            'induction_status' => $row->inductionStatus($today, $days)->value,
            'last_induction_on' => $row->last_induction_on?->toDateString(),
            'next_refresher_due' => $row->next_refresher_due?->toDateString(),
            'certificate_status' => $row->certificateStatus($today, $days)?->value,
            'nearest_certificate_expiry' => $row->nearest_certificate_expiry?->toDateString(),
            'id_status' => $row->idStatus($today, $days)->value,
            'nearest_id_expiry' => $row->nearest_id_expiry?->toDateString(),
            'missing_hr' => $row->missing_hr,
            'missing_hse' => $row->missing_hse,
            'missing_medical' => $row->missing_medical,
        ];
    }
}
