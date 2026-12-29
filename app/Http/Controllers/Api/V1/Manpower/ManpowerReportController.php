<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Exports\ManpowerReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\ReportRequest;
use App\Http\Resources\ProjectResource;
use App\Models\User;
use App\Services\Manpower\AbsentList;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\ManpowerReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The Daily Manpower Report of a project, on screen and as Excel, and its absent list (manpower.report and manpower.absent on the project). */
final class ManpowerReportController extends Controller
{
    public function __construct(private readonly ManpowerReport $report, private readonly AbsentList $absentList) {}

    public function options(Request $request, ManpowerAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'projects' => ProjectResource::collection($access->projects($user, 'manpower.report.view')->orderByDesc('is_head_office')->orderBy('code')->get()),
        ]]);
    }

    public function show(ReportRequest $request): JsonResponse
    {
        return response()->json(['data' => [
            ...Arr::except($this->report->day($request->project(), $request->day()), 'people'),
            'month' => $this->report->month($request->project(), $request->day()),
        ]]);
    }

    public function export(ReportRequest $request, ManpowerAccess $access): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = $request->project();
        $date = $request->day();

        return Excel::download(new ManpowerReportExport(
            $project, $date, $this->report->day($project, $date), $this->report->month($project, $date),
            $access->can($user, 'manpower.absent.view', $project->id) ? $this->absentList->people($project, $date) : null,
            $this->absentList->confirmation($project, $date),
        ), 'daily-manpower-'.Str::slug($project->code)."-{$date}.xlsx");
    }

    public function absent(ReportRequest $request): JsonResponse
    {
        $project = $request->project();
        $people = $this->absentList->people($project, $request->day());
        $confirmed = $this->absentList->confirmation($project, $request->day());

        return response()->json(['data' => [
            'people' => $people,
            ...$this->absentList->notAbsent($project, $request->day()),
            'confirmation' => $confirmed === null ? null : [
                'by' => $confirmed->author?->name,
                'at' => $confirmed->created_at->toIso8601String(),
                'people' => count($confirmed->people),
                ...$this->absentList->changes($confirmed, $people),
            ],
        ]]);
    }

    public function confirm(ReportRequest $request): JsonResponse
    {
        if (! $this->absentList->confirm($request->project(), $request->day(), (int) $request->validated('people'))) {
            throw ValidationException::withMessages(['people' => 'The list has changed since you opened it. Check it again.']);
        }

        return $this->absent($request);
    }
}
