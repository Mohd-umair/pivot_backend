<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Enums\ImportType;
use App\Exports\PpeRegisterImportErrorsExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\AnalysePpeRegisterImportRequest;
use App\Http\Requests\Ppe\StorePpeRegisterImportRequest;
use App\Http\Resources\ImportBatchResource;
use App\Models\ImportBatch;
use App\Models\Project;
use App\Models\User;
use App\Services\Ppe\PpeRegister;
use App\Services\Ppe\PpeRegisterImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import of old site PPE registers: upload, preview with the chosen options,
 * confirm, and the report of rows that could not be imported. Only the
 * uploader's own PPE register imports resolve here; anything else is 404.
 */
final class PpeRegisterImportController extends Controller
{
    public function __construct(
        private readonly PpeRegisterImportService $imports,
        private readonly PpeRegister $register,
    ) {}

    public function store(StorePpeRegisterImportRequest $request): JsonResponse
    {
        $batch = $this->imports->upload($this->user($request), $request->upload());

        return (new ImportBatchResource($batch->load('file')))->response()->setStatusCode(201);
    }

    public function show(Request $request, ImportBatch $importBatch): ImportBatchResource
    {
        $this->own($request, $importBatch);

        return new ImportBatchResource($importBatch->load('file'));
    }

    public function analyse(AnalysePpeRegisterImportRequest $request, ImportBatch $importBatch): ImportBatchResource
    {
        $this->own($request, $importBatch);
        /** @var Project $project */
        $project = $request->project();
        $batch = $this->imports->analyse(
            $importBatch,
            $project,
            (string) $request->validated('sheet'),
            (int) $request->validated('header_row'),
            $request->mapping(),
            $request->choices(),
        );

        return new ImportBatchResource($batch->load('file'));
    }

    public function confirm(Request $request, ImportBatch $importBatch): ImportBatchResource
    {
        $this->own($request, $importBatch);
        $project = $this->imports->projectOf($importBatch);
        abort_if($project !== null && ! $this->register->canIssue($this->user($request), $project->id), 403);

        return new ImportBatchResource($this->imports->confirm($importBatch, $this->user($request))->load('file'));
    }

    public function errors(Request $request, ImportBatch $importBatch): BinaryFileResponse
    {
        $this->own($request, $importBatch);

        return Excel::download(new PpeRegisterImportErrorsExport($importBatch), 'ppe-register-import-errors.xlsx');
    }

    /** The user's own PPE register import, in their company. */
    private function own(Request $request, ImportBatch $batch): void
    {
        $user = $this->user($request);
        abort_unless(
            $batch->type === ImportType::PpeRegister
                && (int) $batch->company_id === (int) $user->company_id
                && (int) $batch->created_by === (int) $user->id,
            404,
        );
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
