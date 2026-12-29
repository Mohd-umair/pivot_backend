<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Employees;

use App\Contracts\Audit\SensitiveAccessLogger;
use App\Enums\SensitiveAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\DocumentRequest;
use App\Http\Resources\Employees\IdentityDocumentResource;
use App\Models\Employee;
use App\Models\EmployeeIdentityDocument;
use App\Models\User;
use App\Services\Employees\EmployeeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Passport / visa / Emirates ID / insurance of one employee. Listing shows
 * masked numbers (employees.documents.view); revealing a number needs
 * employees.documents.reveal on the employee's project and is written to
 * sensitive_access_logs (who, when, which document, from which IP).
 */
final class EmployeeDocumentController extends Controller
{
    public function __construct(
        private readonly EmployeeService $employees,
        private readonly SensitiveAccessLogger $accessLog,
    ) {}

    public function index(Employee $employee): AnonymousResourceCollection
    {
        Gate::authorize('employees.documents.view', $employee);

        return IdentityDocumentResource::collection(
            $employee->identityDocuments()->with(['file', 'backFile'])->orderBy('doc_type')->orderByDesc('expiry_date')->get()
        );
    }

    public function store(DocumentRequest $request, Employee $employee): JsonResponse
    {
        /** @var array{doc_type: string, doc_number: string, provider?: string|null, issue_date?: string|null, expiry_date?: string|null} $data */
        $data = $request->payload();

        return (new IdentityDocumentResource($this->employees->addDocument($employee, $data)))
            ->response()->setStatusCode(201);
    }

    public function update(DocumentRequest $request, Employee $employee, EmployeeIdentityDocument $identityDocument): IdentityDocumentResource
    {
        return new IdentityDocumentResource($this->employees->updateDocument($identityDocument, $request->payload()));
    }

    public function destroy(Employee $employee, EmployeeIdentityDocument $identityDocument): Response
    {
        Gate::authorize('employees.documents.delete', $employee);
        $this->employees->deleteDocument($identityDocument);

        return response()->noContent();
    }

    public function reveal(Request $request, Employee $employee, EmployeeIdentityDocument $identityDocument): JsonResponse
    {
        Gate::authorize('employees.documents.reveal', $employee);

        /** @var User $user */
        $user = $request->user();
        $this->accessLog->record(SensitiveAction::ViewSensitive, $user, $employee, $request, [
            'document' => $identityDocument->public_id,
            'doc_type' => $identityDocument->doc_type->value,
        ]);

        return response()
            ->json(['data' => ['id' => $identityDocument->public_id, 'doc_number' => $identityDocument->doc_number]])
            ->header('Cache-Control', 'no-store, private');
    }
}
