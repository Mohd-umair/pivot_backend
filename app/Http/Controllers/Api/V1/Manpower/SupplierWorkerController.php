<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Exports\SupplierWorkerTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\SupplierWorkerImportRequest;
use App\Http\Requests\Manpower\SupplierWorkerListRequest;
use App\Http\Requests\Manpower\SupplierWorkerRequest;
use App\Http\Resources\Manpower\SupplierWorkerResource;
use App\Http\Resources\ProjectResource;
use App\Models\LabourSupplier;
use App\Models\SupplierWorker;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\SupplierWorkerImport;
use App\Services\Manpower\SupplierWorkers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Workers of labour suppliers, on the projects where the user holds manpower.supplier-workers. */
final class SupplierWorkerController extends Controller
{
    public function __construct(private readonly ManpowerAccess $access, private readonly SupplierWorkers $workers) {}

    public function index(SupplierWorkerListRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $like = $request->likePattern();
        $query = SupplierWorker::query()
            ->whereIn('project_id', $this->access->projects($user, 'manpower.supplier-workers.view')
                ->when($request->validated('project'), static fn (Builder $q, string $id) => $q->where('public_id', $id))->select('id'))
            ->when($request->validated('supplier'), static fn (Builder $q, string $id) => $q
                ->whereIn('labour_supplier_id', LabourSupplier::withTrashed()->where('public_id', $id)->select('id')))
            ->when($like, static fn (Builder $q, string $text) => $q->where(static fn (Builder $w) => $w
                ->where('punch_no', 'like', $text)->orWhere('name', 'like', $text)->orWhere('trade', 'like', $text)));

        $totals = (clone $query)->toBase()
            ->selectRaw('COALESCE(SUM(CASE WHEN is_active THEN 1 ELSE 0 END), 0) AS active, COUNT(*) AS every_worker')
            ->selectRaw('COUNT(DISTINCT CASE WHEN is_active THEN labour_supplier_id END) AS suppliers')->first();

        return SupplierWorkerResource::collection($query
            ->when($request->validated('status'), static fn (Builder $q, string $status) => $q->where('is_active', $status === 'active'))
            ->with(['supplier', 'project'])->orderByDesc('id')
            ->paginate($request->perPage())->withQueryString())
            ->additional(['totals' => [
                'active' => (int) $totals?->active,
                'left' => (int) $totals?->every_worker - (int) $totals?->active,
                'suppliers' => (int) $totals?->suppliers,
            ]]);
    }

    /** What the zone and supplier worker forms offer: projects the user sees on either page, supplier names and trades already used. */
    public function options(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $permissions = ['manpower.zones.view', 'manpower.supplier-workers.view'];
        abort_unless(Gate::any($permissions), 403);

        return response()->json(['data' => [
            'projects' => ProjectResource::collection($this->access->projects($user, ...$permissions)->orderByDesc('is_head_office')->orderBy('code')->get()),
            'suppliers' => LabourSupplier::query()->where('company_id', $user->company_id)->orderBy('name')->get(['public_id', 'name'])
                ->map(static fn (LabourSupplier $s): array => ['id' => $s->public_id, 'name' => $s->name]),
            'trades' => SupplierWorker::query()->where('company_id', $user->company_id)->whereNotNull('trade')
                ->distinct()->orderBy('trade')->limit(200)->pluck('trade'),
        ]]);
    }

    public function store(SupplierWorkerRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $worker = $this->workers->save((int) $user->company_id, $request->workerData());

        return (new SupplierWorkerResource($worker))->response()->setStatusCode(201);
    }

    public function update(SupplierWorkerRequest $request, SupplierWorker $supplierWorker): SupplierWorkerResource
    {
        return new SupplierWorkerResource($this->workers->save($supplierWorker->company_id, $request->workerData(), $supplierWorker)->refresh());
    }

    public function destroy(Request $request, SupplierWorker $supplierWorker): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($supplierWorker->company_id === $user->company_id && $this->access->can($user, 'manpower.supplier-workers.delete', $supplierWorker->project_id), 403);
        $this->workers->delete($supplierWorker);

        return response()->noContent();
    }

    public function import(SupplierWorkerImportRequest $request, SupplierWorkerImport $import): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $import->run($user, $request->project(), (string) $request->upload()->getRealPath(), $request->boolean('save'))]);
    }

    public function template(): BinaryFileResponse
    {
        return Excel::download(new SupplierWorkerTemplateExport, 'supplier-workers.xlsx');
    }
}
