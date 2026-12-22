<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Erp;

use App\Http\Controllers\Controller;
use App\Http\Requests\Erp\StartErpSyncRequest;
use App\Http\Resources\Erp\ErpSyncErrorResource;
use App\Http\Resources\Erp\ErpSyncRunResource;
use App\Models\ErpSyncRun;
use App\Models\User;
use App\Services\Erp\ErpSyncRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;

/** Admin > ERP sync (route group: can:erp.sync, company-wide only). */
final class ErpSyncController extends Controller
{
    public function __construct(private readonly ErpSyncRunner $runner) {}

    /** Runs, newest first, with the schedule settings for the page header. */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $perPage = max(1, min(100, (int) $request->integer('per_page', 20)));

        $page = ErpSyncRun::query()->where('company_id', $user->company_id)
            ->withCount('errors')
            ->latest('id')
            ->paginate($perPage);

        $lastOk = ErpSyncRun::query()->where('company_id', $user->company_id)
            ->where('status', 'completed')->where('dry_run', false)->latest('id')->value('finished_at');

        return ErpSyncRunResource::collection($page)->additional(['meta' => [
            'scheduled' => (bool) config('erp.enabled'),
            'every_minutes' => (int) config('erp.every_minutes'),
            'last_success_at' => $lastOk === null ? null : Carbon::parse($lastOk)->toIso8601String(),
        ]]);
    }

    public function show(Request $request, ErpSyncRun $erpSyncRun): ErpSyncRunResource
    {
        $this->sameCompany($request, $erpSyncRun);

        return new ErpSyncRunResource($erpSyncRun->loadCount('errors'));
    }

    /** "Sync now": queued, answers at once; the page polls the run. */
    public function store(StartErpSyncRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $run = $this->runner->queue($user, $request->dryRun());

        return (new ErpSyncRunResource($run))->response()->setStatusCode(202);
    }

    public function errors(Request $request, ErpSyncRun $erpSyncRun): AnonymousResourceCollection
    {
        $this->sameCompany($request, $erpSyncRun);
        $perPage = max(1, min(200, (int) $request->integer('per_page', 50)));
        $search = trim((string) $request->query('search', ''));

        return ErpSyncErrorResource::collection(
            $erpSyncRun->errors()
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('employee_no', 'like', '%'.addcslashes($search, '%_\\').'%')
                    ->orWhere('message', 'like', '%'.addcslashes($search, '%_\\').'%')))
                ->orderBy('id')
                ->paginate($perPage)
        );
    }

    private function sameCompany(Request $request, ErpSyncRun $run): void
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($run->company_id === $user->company_id, 404);
    }
}
