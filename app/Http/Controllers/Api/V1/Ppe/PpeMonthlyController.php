<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Exports\PpeMonthlyExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeMonthlyRequest;
use App\Http\Resources\Ppe\PpeDeductionResource;
use App\Http\Resources\Ppe\PpeMonthlyResource;
use App\Models\User;
use App\Services\Ppe\PpeMonthly;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The monthly PPE report: what was given in a month, the deductions, and both as one Excel file. */
final class PpeMonthlyController extends Controller
{
    public function __construct(private readonly PpeMonthly $monthly) {}

    public function summary(PpeMonthlyRequest $request): PpeMonthlyResource
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();

        return new PpeMonthlyResource([
            'month' => $request->month(),
            'totals' => $this->monthly->totals($user, $filters),
            'items' => $this->monthly->items($user, $filters),
            'reasons' => $this->monthly->reasons($user, $filters),
            'projects' => $this->monthly->projects($user, $filters),
        ]);
    }

    public function deductions(PpeMonthlyRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $totals = $this->monthly->totals($user, $filters);

        return PpeDeductionResource::collection(
            $this->monthly->deductions($user, $filters)->paginate($request->perPage())->withQueryString()
        )->additional(['totals' => ['count' => $totals['deduction_count'], 'amount' => $totals['deductions']]]);
    }

    public function export(PpeMonthlyRequest $request, SensitiveAccessLogger $log): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $month = $request->month()->format('Y-m');

        $log->record(SensitiveAction::Export, $user, null, $request, [
            'export' => 'ppe_monthly',
            'filters' => array_filter($filters, static fn (mixed $v): bool => $v !== null && $v !== ''),
            'rows' => $this->monthly->totals($user, $filters)['deduction_count'],
        ]);

        return Excel::download(new PpeMonthlyExport(
            $this->monthly->items($user, $filters),
            $this->monthly->reasons($user, $filters),
            ($filters['project_id'] ?? null) === null ? $this->monthly->projects($user, $filters) : null,
            $this->monthly->deductions($user, $filters),
        ), "ppe-monthly-{$month}.xlsx");
    }
}
