<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Employees;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use App\Services\Employees\EmployeeHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** GET /employees/{employee}/history: who changed what on this record, newest first. */
final class EmployeeHistoryController extends Controller
{
    public function __invoke(Request $request, Employee $employee, EmployeeHistory $history, PermissionResolver $permissions): JsonResponse
    {
        Gate::authorize('employees.list.view', $employee);
        /** @var User $user */
        $user = $request->user();
        $perPage = min(100, max(1, $request->integer('per_page', 25)));

        $page = $history->page($employee, $permissions->for($user)->on($employee->current_project_id), $perPage);

        return response()->json([
            'data' => $page->items(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
