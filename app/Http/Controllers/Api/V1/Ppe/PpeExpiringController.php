<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Exports\PpeExpiringExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeExpiringRequest;
use App\Http\Resources\Ppe\PpeExpiringLineResource;
use App\Models\User;
use App\Services\Ppe\PpeExpiring;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Expiring PPE: what workers hold that has expired or expires soon, and its Excel file. */
final class PpeExpiringController extends Controller
{
    public function __construct(private readonly PpeExpiring $expiring) {}

    public function index(PpeExpiringRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $today = $this->today();

        return PpeExpiringLineResource::collection(
            $this->expiring->query($user, $request->permission(), $filters, $today)->paginate($request->perPage())->withQueryString()
        )->additional([
            'totals' => $this->expiring->totals($user, $request->permission(), $filters, $today),
            'meta' => ['days' => $filters['days'] ?? $this->expiring->defaultDays()],
        ]);
    }

    public function export(PpeExpiringRequest $request, SensitiveAccessLogger $log): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $filters = $request->filters();
        $today = $this->today();
        $totals = $this->expiring->totals($user, $request->permission(), $filters, $today);

        $log->record(SensitiveAction::Export, $user, null, $request, [
            'export' => 'ppe_expiring',
            'filters' => array_filter($filters, static fn (mixed $v): bool => $v !== null && $v !== ''),
            'rows' => $totals['expired'] + $totals['due_soon'],
        ]);

        return Excel::download(
            new PpeExpiringExport($this->expiring->query($user, $request->permission(), $filters, $today)),
            'expiring-ppe-'.$today->format('Y-m-d').'.xlsx',
        );
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
    }
}
