<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\EmployeeLookupRequest;
use App\Http\Resources\UserEmployeeResource;
use App\Models\User;
use App\Services\Admin\UserAdministrationService;
use Illuminate\Validation\ValidationException;

/** "Add user": the employee with exactly this ID, to fill in the form. */
final class EmployeeLookupController extends Controller
{
    public function __invoke(EmployeeLookupRequest $request, UserAdministrationService $users): UserEmployeeResource
    {
        /** @var User $actor */
        $actor = $request->user();
        $employee = $users->findEmployee($actor, $request->string('employee_no')->toString());
        $problem = $users->employeeProblem($employee);

        if ($employee === null || $problem !== null) {
            throw ValidationException::withMessages(['employee_no' => $problem ?? '']);
        }

        return new UserEmployeeResource($employee->load(['position', 'currentProject']));
    }
}
