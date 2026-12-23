<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Exports\OtherSiteExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\OtherSiteRequest;
use App\Http\Resources\Attendance\OtherSiteRowResource;
use App\Models\AttendanceDevice;
use App\Models\User;
use App\Services\Attendance\AttendanceSyncRunner;
use App\Services\Attendance\OtherSiteReport;
use App\Services\Attendance\SiteTransferRaiser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Workers punching at another site than their current project, and the Excel file (view only). */
final class OtherSiteController extends Controller
{
    public function __construct(
        private readonly OtherSiteReport $report,
        private readonly AttendanceSyncRunner $runner,
        private readonly SiteTransferRaiser $transfers,
    ) {}

    public function index(OtherSiteRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $companyId = (int) $user->company_id;
        $filters = $request->filters();
        $away = $this->report->away($companyId, $filters);
        $rows = $away->filter(static fn (array $r): bool => $r['days'] >= $filters['min_days'])->values();
        $requestDays = $this->transfers->requestDays();
        $page = LengthAwarePaginator::resolveCurrentPage();

        return OtherSiteRowResource::collection(new LengthAwarePaginator(
            $rows->forPage($page, $request->perPage())->values(), $rows->count(), $request->perPage(), $page,
        ))->additional([
            'totals' => [
                'away' => $away->count(),
                // Long enough for a transfer request; the days come from Settings.
                'request' => $away->filter(static fn (array $r): bool => $r['days'] >= $requestDays)->count(),
            ],
            'request_days' => $requestDays,
            'devices_without_project' => AttendanceDevice::query()->where('company_id', $companyId)
                ->where('is_counted', true)->whereDoesntHave('projects')->count(),
            'sync' => $this->runner->status($companyId),
        ]);
    }

    public function export(OtherSiteRequest $request, SensitiveAccessLogger $log): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $rows = $this->report->rows((int) $user->company_id, $filters);

        $log->record(SensitiveAction::Export, $user, null, $request, [
            'export' => 'at_another_site',
            'filters' => array_filter($filters, static fn (mixed $v): bool => $v !== null && $v !== ''),
            'rows' => $rows->count(),
        ]);

        return Excel::download(
            new OtherSiteExport($rows),
            'at-another-site-'.now((string) config('induction.timezone'))->format('Y-m-d').'.xlsx',
        );
    }
}
