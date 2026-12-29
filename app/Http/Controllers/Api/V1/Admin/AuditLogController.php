<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AuditLogRequest;
use App\Models\User;
use App\Services\Audit\AuditTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Spatie\Activitylog\Models\Activity;

/** Admin > Audit log (route group: can:admin.audit.view, company-wide only). */
final class AuditLogController extends Controller
{
    public function __construct(private readonly AuditTrail $trail) {}

    /** Changes: activity_log. */
    public function activity(AuditLogRequest $request): JsonResponse
    {
        return $this->page($this->trail->activity($request->filters(), $request->perPage()));
    }

    /** Sensitive views, QR scans, exports and file downloads: sensitive_access_logs. */
    public function access(AuditLogRequest $request): JsonResponse
    {
        return $this->page($this->trail->access($request->filters(), $request->perPage()));
    }

    /** Values for the filter drop-downs. */
    public function options(): JsonResponse
    {
        return response()->json(['data' => [
            'logs' => Activity::query()->whereNotNull('log_name')->distinct()->orderBy('log_name')->pluck('log_name'),
            'events' => Activity::query()->whereNotNull('event')->distinct()->orderBy('event')->pluck('event'),
            'actions' => array_map(fn (SensitiveAction $a): array => [
                'value' => $a->value, 'label' => AuditTrail::actionLabel($a),
            ], SensitiveAction::cases()),
            'users' => User::query()->withTrashed()->orderBy('name')->get(['public_id', 'name', 'email'])
                ->map(fn (User $u): array => ['id' => $u->public_id, 'name' => $u->name, 'email' => $u->email])->values(),
        ]]);
    }

    /** @param LengthAwarePaginator<int, array<string, mixed>> $page */
    private function page(LengthAwarePaginator $page): JsonResponse
    {
        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
