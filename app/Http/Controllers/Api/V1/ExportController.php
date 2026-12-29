<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\ExportReportRequest;
use App\Models\User;
use App\Services\Reports\ReportExporter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Excel downloads with the employee list's filters (each has its own permission; logged). */
final class ExportController extends Controller
{
    public function __construct(private readonly ReportExporter $exporter) {}

    public function employees(ExportReportRequest $request): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->exporter->employees($user, $request->filters(), $request);
    }

    public function compliance(ExportReportRequest $request): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->exporter->compliance($user, $request->filters(), $request);
    }
}
