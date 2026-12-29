<?php

declare(strict_types=1);

namespace App\Http\Resources\Employees;

use App\Models\EmployeeCompliance;
use App\Services\Compliance\ComplianceWindow;
use App\Support\Auth\ComplianceVisibility;

/**
 * Compliance block shared by the list row, the profile and the scan card. What
 * the user may not see on the employee's project is null.
 */
final class ComplianceSummary
{
    /** @return array<string, mixed>|null */
    public static function of(?EmployeeCompliance $row, ComplianceVisibility $visible): ?array
    {
        if ($row === null) {
            return null; // not active: no compliance tracking
        }

        $window = app(ComplianceWindow::class);
        $today = $window->today();
        $days = $window->dueSoonDays();

        $on = $row->current_project_id;
        $inductions = ComplianceVisibility::covers($visible->inductions, $on);
        $certificates = ComplianceVisibility::covers($visible->certificates, $on);
        $documents = ComplianceVisibility::covers($visible->documents, $on);

        return [
            'induction_status' => $inductions ? $row->inductionStatus($today, $days)->value : null,
            'last_induction_on' => ! $inductions ? null : $row->last_induction_on?->toDateString(),
            'next_refresher_due' => ! $inductions ? null : $row->next_refresher_due?->toDateString(),
            'certificate_status' => ! $certificates ? null : $row->certificateStatus($today, $days)?->value,
            'nearest_certificate_expiry' => ! $certificates ? null : $row->nearest_certificate_expiry?->toDateString(),
            'id_status' => $documents ? $row->idStatus($today, $days)->value : null,
            'nearest_id_expiry' => ! $documents ? null : $row->nearest_id_expiry?->toDateString(),
            'missing_hr' => $row->missing_hr,
            'missing_hse' => $inductions ? $row->missing_hse : null,
            'missing_medical' => ComplianceVisibility::covers($visible->medical, $on) ? $row->missing_medical : null,
        ];
    }
}
