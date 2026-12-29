<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Exports\SupplierTimesheetTemplateExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\TimesheetRequest;
use App\Http\Resources\ProjectResource;
use App\Models\LabourSupplier;
use App\Models\SupplierWorker;
use App\Models\User;
use App\Services\Manpower\ClosedMonths;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\SupplierTimesheetImport;
use App\Services\Manpower\SupplierTimesheets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Supplier timesheets against our attendance: seen with manpower.view, uploaded and settled with manpower.correct. */
final class SupplierTimesheetController extends Controller
{
    public function __construct(private readonly SupplierTimesheets $timesheets) {}

    public function options(Request $request, ManpowerAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'projects' => ProjectResource::collection($access->projects($user, ManpowerAccess::VIEW)->orderByDesc('is_head_office')->orderBy('code')->get()),
            // Projects where the user may upload and settle.
            'change' => $access->projects($user, ManpowerAccess::CORRECT)->pluck('public_id'),
            'suppliers' => LabourSupplier::query()->where('company_id', $user->company_id)->orderBy('name')->get(['public_id', 'name'])
                ->map(static fn (LabourSupplier $s): array => ['id' => $s->public_id, 'name' => $s->name]),
        ]]);
    }

    public function index(TimesheetRequest $request, ClosedMonths $closed): JsonResponse
    {
        return response()->json(['data' => [
            'closed' => $closed->has($request->project()->id, $request->month()),
            'suppliers' => $this->timesheets->month($request->project(), $request->month()),
        ]]);
    }

    public function store(TimesheetRequest $request, SupplierTimesheetImport $import): JsonResponse
    {
        $file = $request->upload();

        return response()->json(['data' => $import->run($request->project(), $request->supplier(), $request->month(),
            (string) $file->getRealPath(), $file->getClientOriginalName(), $request->boolean('save'))]);
    }

    public function settle(TimesheetRequest $request): Response
    {
        if (! $this->timesheets->settle($request->project(), $request->supplier(), $request->month(), (string) $request->validated('punch_no'),
            (int) $request->validated('differences'), (string) $request->validated('reason'))) {
            throw ValidationException::withMessages(['punch_no' => 'The differences of this worker have changed since you opened the page. Check them again.']);
        }

        return response()->noContent();
    }

    /** The file to fill in, with the workers of the supplier when one is given. */
    public function template(TimesheetRequest $request): BinaryFileResponse
    {
        $workers = $request->filled('supplier')
            ? array_values(SupplierWorker::query()->where('project_id', $request->project()->id)->where('labour_supplier_id', $request->supplier()->id)->where('is_active', true)->orderBy('punch_no')->get(['punch_no', 'name'])
                ->map(static fn (SupplierWorker $w): array => [$w->punch_no, $w->name])->all())
            : [];

        return Excel::download(new SupplierTimesheetTemplateExport($request->month(), $workers), "supplier-timesheet-{$request->month()}.xlsx");
    }
}
