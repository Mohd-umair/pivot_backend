<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Attendance;

use App\Enums\SiteTransferStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\DecideSiteTransferRequest;
use App\Http\Requests\Attendance\SiteTransferListRequest;
use App\Http\Resources\Attendance\SiteTransferRequestResource;
use App\Models\SiteTransferRequest;
use App\Models\User;
use App\Services\Attendance\SiteTransferNotifier;
use App\Services\Attendance\SiteTransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Transfer requests raised from punches: the list, OK and Reject. */
final class SiteTransferRequestController extends Controller
{
    private const array WITH = ['employee.position', 'employee.currentProject', 'fromProject', 'toProject', 'projects', 'decidedBy'];

    public function __construct(private readonly SiteTransferService $requests) {}

    public function index(SiteTransferListRequest $request): AnonymousResourceCollection
    {
        $user = $this->user($request);
        $filtered = fn (string $list): Builder => $this->filter($this->requests->on($user, 'attendance.transfer-requests.view'), $list, $request->projectId(), $request->search());

        $page = $filtered($request->list())->with(self::WITH)
            ->when($request->list() === 'waiting',
                static fn (Builder $q) => $q->orderByDesc('id'),
                static fn (Builder $q) => $q->orderByDesc('decided_at')->orderByDesc('id'))
            ->paginate($request->perPage());

        return SiteTransferRequestResource::collection($page)->additional(['totals' => [
            'waiting' => $filtered('waiting')->count(),
            'erp' => $filtered('erp')->count(),
        ]]);
    }

    public function approve(DecideSiteTransferRequest $request, string $id): SiteTransferRequestResource
    {
        $user = $this->user($request);

        return $this->show($this->requests->approve($this->find($user, $id), $user, $request->project()));
    }

    public function reject(DecideSiteTransferRequest $request, string $id): SiteTransferRequestResource
    {
        $user = $this->user($request);

        return $this->show($this->requests->reject($this->find($user, $id), $user, $request->note()));
    }

    /**
     * @param  Builder<SiteTransferRequest>  $query
     * @return Builder<SiteTransferRequest>
     */
    private function filter(Builder $query, string $list, ?int $projectId, string $search): Builder
    {
        match ($list) {
            'decided' => $query->whereIn('status', [SiteTransferStatus::Approved, SiteTransferStatus::Rejected]),
            // Moved again since then? Then the ERP has nothing to catch up with here.
            'erp' => $query->where('erp_waiting', true)->whereHas('employee', static fn (Builder $e) => $e
                ->whereNull('employees.deleted_at')->whereColumn('employees.current_project_id', 'site_transfer_requests.to_project_id')),
            default => $query->where('status', SiteTransferStatus::Pending),
        };
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $query
            ->when($projectId !== null, static fn (Builder $q) => $q->where(static fn (Builder $w) => $w
                ->where('from_project_id', $projectId)->orWhereHas('projects', static fn (Builder $p) => $p->where('projects.id', $projectId))))
            ->when($search !== '', static fn (Builder $q) => $q->whereHas('employee', static fn (Builder $e) => $e
                ->where(static fn (Builder $w) => $w->where('employee_no', 'like', $like)->orWhere('full_name', 'like', $like))));
    }

    private function find(User $user, string $id): SiteTransferRequest
    {
        return $this->requests->on($user, SiteTransferNotifier::PERMISSION)->where('public_id', $id)->firstOrFail();
    }

    private function show(SiteTransferRequest $request): SiteTransferRequestResource
    {
        return new SiteTransferRequestResource($request->load(self::WITH));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
