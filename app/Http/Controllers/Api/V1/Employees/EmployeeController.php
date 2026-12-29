<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Employees;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\EmployeePhotosRequest;
use App\Http\Requests\Employees\IndexEmployeesRequest;
use App\Http\Requests\Employees\StoreEmployeeRequest;
use App\Http\Requests\Employees\UpdateEmployeeHrRequest;
use App\Http\Resources\Employees\EmployeeListResource;
use App\Http\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Queries\EmployeeListQuery;
use App\Queries\EmployeeListSummary;
use App\Services\Employees\EmployeeService;
use App\Services\Employees\SmallPhotos;
use App\Support\Auth\ComplianceVisibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Employees (HR part). Route model binding goes through ProjectScope, so an
 * employee outside the user's projects answers 404 before any code here runs.
 */
final class EmployeeController extends Controller
{
    private const array PROFILE_RELATIONS = [
        'position', 'currentProject', 'department', 'nationality', 'compliance', 'activeHelmetTag', 'emergencyContacts',
    ];

    public function __construct(private readonly EmployeeService $employees) {}

    public function index(IndexEmployeesRequest $request, EmployeeListQuery $query): AnonymousResourceCollection
    {
        /** @var array{search?: string|null, project?: list<string>, contract_type?: list<string>, position?: list<string>, status?: list<string>, compliance?: string|null, tag?: string|null, with_tag?: bool|string, sort?: string|null, direction?: string|null} $filters */
        $filters = $request->validated();

        return EmployeeListResource::collection(
            $query->build($filters)->paginate($request->perPage())->withQueryString()
        );
    }

    /** Small photos of the rows on the screen, asked for after the list itself. */
    public function photos(EmployeePhotosRequest $request, SmallPhotos $photos): JsonResponse
    {
        $found = Employee::query()->whereNotNull('photo_file_id')->with('photo')->whereIn('public_id', $request->people())->get();

        return response()->json(['data' => (object) $photos->of($found)], 200, ['Cache-Control' => 'no-store, private']);
    }

    /** Numbers for the cards above the list, for the same filters. */
    public function summary(IndexEmployeesRequest $request, EmployeeListSummary $summary, PermissionResolver $permissions): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array{search?: string|null, project?: list<string>, contract_type?: list<string>, position?: list<string>, status?: list<string>, compliance?: string|null, tag?: string|null, with_tag?: bool|string, sort?: string|null, direction?: string|null} $filters */
        $filters = $request->validated();

        return response()->json([
            'data' => $summary->counts($filters, ComplianceVisibility::for($permissions->for($user))),
        ]);
    }

    public function show(Employee $employee): EmployeeResource
    {
        Gate::authorize('employees.list.view', $employee);

        return new EmployeeResource($this->loadProfile($employee));
    }

    public function store(StoreEmployeeRequest $request): JsonResponse
    {
        /** @var Project $project */
        $project = $request->project();

        $employee = $this->employees->create(
            $request->employeeAttributes(),
            $project,
            $request->startDate(),
            $request->documents(),
            $request->contacts(),
        );

        return (new EmployeeResource($this->loadProfile($employee)))->response()->setStatusCode(201);
    }

    public function updateHr(UpdateEmployeeHrRequest $request, Employee $employee): EmployeeResource
    {
        $this->employees->updateHr($employee, $request->employeeAttributes());

        return new EmployeeResource($this->loadProfile($employee));
    }

    public function destroy(Employee $employee): Response
    {
        Gate::authorize('employees.list.delete', $employee);
        $this->employees->delete($employee);

        return response()->noContent();
    }

    private function loadProfile(Employee $employee): Employee
    {
        return $employee->load(self::PROFILE_RELATIONS)->loadCount(['identityDocuments', 'emergencyContacts']);
    }
}
