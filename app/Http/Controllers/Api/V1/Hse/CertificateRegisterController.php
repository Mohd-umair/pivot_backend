<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hse;

use App\Enums\ComplianceStatus;
use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hse\HseListRequest;
use App\Http\Resources\Hse\CertificateResource;
use App\Models\EmployeeCertificate;
use App\Models\Project;
use App\Services\Compliance\ComplianceService;
use App\Services\Compliance\ComplianceWindow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Certificate expiry list: the current certificate of each type per active
 * worker (replaced ones are history), soonest expiry first, with counts per
 * status. "no_expiry" = a type that never expires.
 */
final class CertificateRegisterController extends Controller
{
    public function __construct(private readonly ComplianceWindow $window) {}

    public function index(HseListRequest $request): JsonResponse
    {
        $base = $this->filtered($request);

        $counts = ['no_expiry' => (clone $base)->whereNull('expires_on')->count()];
        foreach ([ComplianceStatus::Valid, ComplianceStatus::DueSoon, ComplianceStatus::Overdue] as $status) {
            $q = clone $base;
            $this->window->constrain($q, 'expires_on', $status);
            $counts[$status->value] = $q->count();
        }

        $query = clone $base;
        $status = $request->status();
        if ($status === 'no_expiry') {
            $query->whereNull('expires_on');
        } elseif (($s = ComplianceStatus::tryFrom((string) $status)) !== null && $s !== ComplianceStatus::Missing) {
            $this->window->constrain($query, 'expires_on', $s);
        }

        $page = $query
            ->with(['certificateType', 'employee:id,public_id,employee_no,full_name,current_project_id', 'employee.currentProject:id,public_id,code,name'])
            ->orderByRaw('CASE WHEN expires_on IS NULL THEN 1 ELSE 0 END')
            ->orderBy('expires_on')
            ->orderBy('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return response()->json([
            'data' => array_values($page->getCollection()->map(function (EmployeeCertificate $c) {
                $resource = new CertificateResource($c);
                $resource->withEmployee = true;

                return $resource;
            })->all()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'counts' => $counts,
            ],
        ]);
    }

    /** @return Builder<EmployeeCertificate> */
    private function filtered(HseListRequest $request): Builder
    {
        $like = $request->likePattern();
        $type = $request->validated('type');
        $project = $request->project();
        $hseProjects = $request->hseProjectIds();

        return ComplianceService::latestCertificates(EmployeeCertificate::query())
            ->when(is_string($type), fn (Builder $q) => $q->whereHas('certificateType', fn (Builder $t) => $t->where('public_id', $type)))
            // whereHas applies Employee's ProjectScope: only the user's projects.
            ->whereHas('employee', fn (Builder $e) => $e
                ->where('status', EmployeeStatus::Active)
                ->when($hseProjects !== null, fn (Builder $q) => $q->whereIn('current_project_id', $hseProjects ?? []))
                ->when($project, fn (Builder $q, Project $p) => $q->where('current_project_id', $p->id))
                ->when($like !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                    ->where('full_name', 'like', $like)
                    ->orWhere('employee_no', 'like', $like))));
    }
}
