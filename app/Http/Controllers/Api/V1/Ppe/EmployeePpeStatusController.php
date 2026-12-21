<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Http\Controllers\Controller;
use App\Http\Resources\Ppe\PpeWorkerStatusResource;
use App\Models\Employee;
use App\Services\Ppe\PpeWorkerStatus;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/** Each PPE item for one worker: Valid / Due soon / Overdue / Missing and when it was last given. */
final class EmployeePpeStatusController extends Controller
{
    public function __invoke(Employee $employee, PpeWorkerStatus $status): AnonymousResourceCollection
    {
        Gate::authorize('viewPpe', $employee);

        return PpeWorkerStatusResource::collection($status->for($employee));
    }
}
