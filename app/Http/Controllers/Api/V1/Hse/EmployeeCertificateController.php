<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\CertificateRequest;
use App\Http\Resources\Hse\CertificateResource;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Services\Hse\CertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Certificates ("Training") of one worker, grouped by type with the newest
 * first. Older certificates of a type are kept as history (is_current false).
 */
final class EmployeeCertificateController extends Controller
{
    public function __construct(private readonly CertificateService $certificates) {}

    public function index(Employee $employee): JsonResponse
    {
        Gate::authorize('safety.certificates.view', $employee);

        $rows = $employee->certificates()->with(['certificateType', 'file'])->get()
            ->sortBy([
                fn (EmployeeCertificate $a, EmployeeCertificate $b) => strcasecmp($a->certificateType->name, $b->certificateType->name),
                // No expiry counts as the newest.
                fn (EmployeeCertificate $a, EmployeeCertificate $b) => ($b->expires_on === null ? PHP_INT_MAX : $b->expires_on->timestamp) <=> ($a->expires_on === null ? PHP_INT_MAX : $a->expires_on->timestamp),
            ]);

        $seen = [];
        $data = [];
        foreach ($rows as $certificate) {
            $resource = new CertificateResource($certificate);
            $resource->current = ! isset($seen[$certificate->certificate_type_id]);
            $seen[$certificate->certificate_type_id] = true;
            $data[] = $resource;
        }

        return response()->json(['data' => $data]);
    }

    public function store(CertificateRequest $request, Employee $employee): JsonResponse
    {
        /** @var array{certificate_type_id: int, certificate_no?: string|null, provider?: string|null, issued_on?: string|null, expires_on?: string|null} $data */
        $data = $request->payload();
        $certificate = $this->certificates->add($employee, $data);

        return (new CertificateResource($certificate->load('certificateType')))->response()->setStatusCode(201);
    }

    public function update(CertificateRequest $request, Employee $employee, EmployeeCertificate $certificate): CertificateResource
    {
        return new CertificateResource($this->certificates->update($certificate, $request->payload())->load('certificateType'));
    }

    public function destroy(Employee $employee, EmployeeCertificate $certificate): Response
    {
        Gate::authorize('safety.certificates.delete', $employee);
        $this->certificates->delete($certificate);

        return response()->noContent();
    }
}
