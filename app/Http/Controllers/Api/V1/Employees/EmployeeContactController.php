<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Employees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\ContactRequest;
use App\Http\Resources\Employees\EmergencyContactResource;
use App\Models\Employee;
use App\Models\EmployeeEmergencyContact;
use App\Services\Employees\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Emergency contacts of one employee; exactly one is primary (shown on the scan card). */
final class EmployeeContactController extends Controller
{
    public function __construct(private readonly EmployeeService $employees) {}

    public function index(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('employees.contacts.view', $employee);

        return EmergencyContactResource::collection(
            $employee->emergencyContacts()->orderByDesc('is_primary')->orderBy('id')->get()
        );
    }

    public function store(ContactRequest $request, Employee $employee): JsonResponse
    {
        /** @var array{contact_name: string, relationship?: string|null, phone: string, alt_phone?: string|null, is_primary?: bool} $data */
        $data = $request->validated();

        return (new EmergencyContactResource($this->employees->addContact($employee, $data)))
            ->response()->setStatusCode(201);
    }

    public function update(ContactRequest $request, Employee $employee, EmployeeEmergencyContact $emergencyContact): EmergencyContactResource
    {
        /** @var array<string, mixed> $data */
        $data = $request->validated();

        return new EmergencyContactResource($this->employees->updateContact($emergencyContact, $data));
    }

    public function destroy(Employee $employee, EmployeeEmergencyContact $emergencyContact): Response
    {
        Gate::authorize('employees.contacts.delete', $employee);
        $this->employees->deleteContact($emergencyContact);

        return response()->noContent();
    }
}
