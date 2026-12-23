<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Medical;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\ScreeningType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Medical\WorklistRequest;
use App\Http\Resources\Hse\HseRefs;
use App\Models\Employee;
use App\Models\User;
use App\Queries\MedicalWorklistQuery;
use Illuminate\Http\JsonResponse;

/**
 * Nurse worklist: employees waiting for a pre-employment or post-induction
 * screening on the projects where the user has medical.view, with the count
 * of each list for the tabs. Shows no medical data, only who is pending.
 */
final class MedicalWorklistController extends Controller
{
    public function __construct(
        private readonly MedicalWorklistQuery $worklist,
        private readonly PermissionResolver $permissions,
    ) {}

    public function __invoke(WorklistRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = $request->project();
        $projectIds = $project !== null ? [$project->id] : $this->permissions->for($user)->projectIdsWith('medical.view');
        $like = $request->likePattern();
        $workers = $request->workerFilter();
        $type = $request->type();

        $counts = [];
        foreach ([ScreeningType::PreEmployment, ScreeningType::PostInduction] as $t) {
            $counts[$t->value] = $this->worklist->pending($t, $projectIds, $like, $workers)->count();
        }

        $query = $this->worklist->pending($type, $projectIds, $like, $workers)
            ->with(['currentProject:id,public_id,code,name', 'position:id,title'])
            ->withMax('inductions', 'conducted_on');
        $query = $type === ScreeningType::PostInduction
            ? $query->orderByDesc('inductions_max_conducted_on')
            : $query->orderByRaw('CASE WHEN joining_date IS NULL THEN 1 ELSE 0 END')->orderByDesc('joining_date');
        $page = $query->orderBy('full_name')->orderBy('id')->paginate($request->perPage())->withQueryString();

        return response()->json([
            'data' => array_values($page->getCollection()->map(fn (Employee $e): array => [
                'id' => $e->public_id,
                'employee_no' => $e->employee_no,
                'full_name' => $e->full_name,
                'contract_type' => $e->contract_type->value,
                'project' => HseRefs::project($e->currentProject),
                'position' => $e->position?->title,
                'joining_date' => $e->joining_date?->toDateString(),
                'last_induction_on' => self::date($e->getAttribute('inductions_max_conducted_on')),
            ])->all()),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'counts' => $counts,
            ],
        ]);
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? substr($value, 0, 10) : null;
    }
}
