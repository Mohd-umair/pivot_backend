<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Imports;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\ImportType;
use App\Enums\SensitiveAction;
use App\Exports\ImportErrorsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Imports\AnalyseImportRequest;
use App\Http\Requests\Imports\ConfirmImportRequest;
use App\Http\Requests\Imports\StoreImportRequest;
use App\Http\Resources\ImportBatchResource;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Imports\EmployeeImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** HR Excel import: upload, preview (analyse), confirm, progress, error report. */
final class ImportController extends Controller
{
    public function __construct(private readonly EmployeeImportService $imports) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('run', ImportBatch::class);
        /** @var User $user */
        $user = $request->user();

        return ImportBatchResource::collection(
            ImportBatch::query()->with('file')->where('company_id', $user->company_id)->where('type', ImportType::Employees)->latest('id')->limit(20)->get()
        );
    }

    public function store(StoreImportRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $batch = $this->imports->upload($user, $request->upload());

        return (new ImportBatchResource($batch->load('file')))->response()->setStatusCode(202);
    }

    public function show(ImportBatch $importBatch): ImportBatchResource
    {
        Gate::authorize('manage', $importBatch);

        return new ImportBatchResource($importBatch->load('file'));
    }

    public function analyse(AnalyseImportRequest $request, ImportBatch $importBatch): JsonResponse
    {
        $batch = $this->imports->analyse($importBatch, $request->mapping(), $request->sheet(), $request->headerRow(), $request->choices());

        return (new ImportBatchResource($batch->load('file')))->response()->setStatusCode(202);
    }

    public function confirm(ConfirmImportRequest $request, ImportBatch $importBatch): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $batch = $this->imports->confirm(
            $importBatch,
            $user,
            $request->boolean('create_projects'),
            $request->boolean('create_positions'),
            $request->boolean('create_departments', true),
        );

        return (new ImportBatchResource($batch->load('file')))->response()->setStatusCode(202);
    }

    public function errors(Request $request, ImportBatch $importBatch, SensitiveAccessLogger $log): BinaryFileResponse
    {
        Gate::authorize('manage', $importBatch);
        /** @var User $user */
        $user = $request->user();
        $log->record(SensitiveAction::Export, $user, null, $request, ['export' => 'import_errors', 'batch' => $importBatch->public_id]);

        return Excel::download(new ImportErrorsExport($importBatch), "import-errors-{$importBatch->public_id}.xlsx");
    }
}
