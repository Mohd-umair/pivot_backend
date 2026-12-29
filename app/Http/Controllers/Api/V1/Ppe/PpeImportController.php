<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Enums\ImportType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\AnalysePpeImportRequest;
use App\Http\Requests\Ppe\StorePpeImportRequest;
use App\Http\Resources\ImportBatchResource;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Ppe\PpeItemImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PPE item list import with column mapping. Route group can:ppe.items.import.
 * Only PPE imports of the user's own company resolve here; anything else is 404.
 */
final class PpeImportController extends Controller
{
    public function __construct(private readonly PpeItemImportService $imports) {}

    public function store(StorePpeImportRequest $request): JsonResponse
    {
        $batch = $this->imports->upload($this->user($request), $request->upload());

        return (new ImportBatchResource($batch->load('file')))->response()->setStatusCode(201);
    }

    public function show(Request $request, ImportBatch $importBatch): ImportBatchResource
    {
        $this->own($request, $importBatch);

        return new ImportBatchResource($importBatch->load('file'));
    }

    public function analyse(AnalysePpeImportRequest $request, ImportBatch $importBatch): ImportBatchResource
    {
        $this->own($request, $importBatch);
        $batch = $this->imports->analyse(
            $importBatch,
            (string) $request->validated('sheet'),
            (int) $request->validated('header_row'),
            $request->mapping(),
            $request->boolean('parse_description'),
        );

        return new ImportBatchResource($batch->load('file'));
    }

    public function confirm(Request $request, ImportBatch $importBatch): ImportBatchResource
    {
        $this->own($request, $importBatch);

        return new ImportBatchResource($this->imports->confirm($importBatch)->load('file'));
    }

    private function own(Request $request, ImportBatch $batch): void
    {
        abort_unless(
            $batch->type === ImportType::PpeItems && (int) $batch->company_id === (int) $this->user($request)->company_id,
            404,
        );
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
