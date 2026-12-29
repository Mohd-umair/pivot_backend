<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Employees;

use App\Exceptions\DomainRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\TransferRequest;
use App\Http\Resources\Employees\AssignmentResource;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Services\Employees\EmployeeTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Transfer history and transfers (POST = transfer; the open assignment is closed). */
final class EmployeeAssignmentController extends Controller
{
    public function __construct(private readonly EmployeeTransferService $transfers) {}

    public function index(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('employees.transfers.view', $employee);

        return AssignmentResource::collection(
            $employee->assignments()->with('project:id,public_id,code,name')->orderByDesc('start_date')->orderByDesc('id')->get()
        );
    }

    public function store(TransferRequest $request, Employee $employee): JsonResponse
    {
        Gate::authorize('employees.transfers.add', $employee);
        /** @var Project $target */
        $target = $request->target();

        $assignment = $this->transfers->transfer($employee, $target, $request->transferDate(), $request->reason());

        return (new AssignmentResource($assignment->load('project')))->response()->setStatusCode(201);
    }

    /**
     * Bulk transfer from the employee list. All or nothing: if any employee
     * cannot be moved, nobody is, and the answer names who and why.
     */
    public function bulk(TransferRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var Project $target */
        $target = $request->target();
        $ids = $request->employeeIds();

        // ProjectScope applies: ids outside the user's projects are simply not found.
        $employees = Employee::query()->whereIn('public_id', $ids)->get();
        if ($employees->count() !== count($ids)) {
            abort(404, 'One or more employees were not found.');
        }
        foreach ($employees as $employee) {
            if (! $user->can('employees.transfers.add', $employee)) {
                abort(403, "You cannot transfer {$employee->employee_no} ({$employee->full_name}).");
            }
        }

        $moved = DB::transaction(function () use ($employees, $target, $request): int {
            $count = 0;
            foreach ($employees as $employee) {
                if ($employee->current_project_id === $target->id) {
                    continue; // already there: nothing to do
                }
                try {
                    $this->transfers->transfer($employee, $target, $request->transferDate(), $request->reason());
                } catch (DomainRuleViolation $e) {
                    throw new DomainRuleViolation("{$employee->employee_no}: {$e->getMessage()}");
                }
                $count++;
            }

            return $count;
        });

        return response()->json(['data' => ['transferred' => $moved, 'unchanged' => $employees->count() - $moved]]);
    }
}
