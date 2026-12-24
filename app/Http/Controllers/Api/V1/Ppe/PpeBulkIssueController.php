<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeBulkIssueRequest;
use App\Models\Employee;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\User;
use App\Queries\PpeWorkerQuery;
use App\Services\Hse\PpeIssueService;
use App\Services\Ppe\PpeRegister;
use App\Services\Ppe\PpeWorkerStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Giving the same PPE to several workers in one save (steps 2 and 3 of Issue PPE). */
final class PpeBulkIssueController extends Controller
{
    public function __construct(
        private readonly PpeWorkerQuery $workers,
        private readonly PpeWorkerStatus $status,
    ) {}

    /** How many of the chosen workers hold each item: valid, due soon, expired. */
    public function held(Request $request, PpeRegister $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->canIssue($user), 403);
        /** @var array{employees: list<string>} $data */
        $data = $request->validate(PpeBulkIssueRequest::workerRules());

        $counts = $this->status->counts($this->employees($user, $data['employees'])->modelKeys());
        $items = PpeItem::query()->whereIn('id', array_keys($counts))->pluck('public_id', 'id');

        $rows = [];
        foreach ($items as $id => $publicId) {
            $rows[] = ['item' => $publicId, ...$counts[$id]];
        }

        return response()->json(['data' => $rows]);
    }

    /** The chosen workers with what they got last of one item and its status, for a size per worker. */
    public function sizes(Request $request, PpeRegister $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->canIssue($user), 403);
        /** @var array{employees: list<string>, item: string} $data */
        $data = $request->validate([...PpeBulkIssueRequest::workerRules(), 'item' => ['required', 'string', 'max:26']]);

        $item = PpeItem::query()->where('public_id', $data['item'])->firstOrFail();
        $employees = $this->employees($user, $data['employees']);
        $status = $this->status;
        $last = $status->lastOf($employees->modelKeys(), $item->id);

        return response()->json(['data' => $employees->map(static function (Employee $e) use ($last, $status): array {
            $line = $last[$e->id] ?? null;

            return [
                'id' => $e->public_id,
                'employee_no' => $e->employee_no,
                'full_name' => $e->full_name,
                'last' => $line === null ? null : [
                    'variant' => $line->variant?->public_id,
                    'label' => $line->variant?->label() ?? $line->size,
                    'size' => $line->size,
                    'issued_on' => $line->issue->issued_on->toDateString(),
                    'status' => $status->status($line)->value,
                    'days_left' => $status->daysLeft($line),
                ],
            ];
        })->values()]);
    }

    /** One PPE issue per worker, all or none. */
    public function store(PpeBulkIssueRequest $request, PpeIssueService $ppe): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $employees = $this->employees($user, $request->employeeIds());
        /** @var array{issue_type: string, issued_on: string, items: list<array{ppe_item_id: int, qty: int, size?: string|null}>} $data */
        $data = $request->payload();

        $held = $request->stillValid() === 'give' ? [] : $this->status->stillValidFor(
            $employees->modelKeys(), array_column($data['items'], 'ppe_item_id'), $data['issued_on'],
        );
        if ($held !== [] && $request->stillValid() === null) {
            return $this->ask($employees, $held);
        }

        $saved = $ppe->issueToMany($employees, $data, array_map(array_keys(...), $held));
        if ($saved === 0) {
            throw ValidationException::withMessages(['still_valid' => 'Nothing to give: every chosen worker still holds these items.']);
        }

        return response()->json(['data' => ['workers' => $saved, 'skipped' => $employees->count() - $saved]], 201);
    }

    /**
     * @param  list<string>  $ids
     * @return Collection<int, Employee>
     */
    private function employees(User $user, array $ids): Collection
    {
        $employees = $this->workers->base($user)->whereIn('public_id', $ids)->orderBy('employee_no')->get();
        $missing = count($ids) - $employees->count();
        if ($missing > 0) {
            throw ValidationException::withMessages(['employees' => $missing === 1
                ? 'You cannot give PPE to 1 of the chosen workers: they left, or moved to another project. Choose the workers again.'
                : "You cannot give PPE to {$missing} of the chosen workers: they left, or moved to another project. Choose the workers again."]);
        }

        return $employees;
    }

    /**
     * Nothing is saved: says who still holds what, so the user can choose.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  array<int, array<int, PpeIssueItem>>  $held
     */
    private function ask(Collection $employees, array $held): JsonResponse
    {
        $names = PpeItem::query()->pluck('name', 'id');
        $rows = [];
        foreach ($employees as $e) {
            $lines = $held[$e->id] ?? [];
            if ($lines !== []) {
                $rows[] = [
                    'employee_no' => $e->employee_no,
                    'full_name' => $e->full_name,
                    'items' => array_values(array_map(static fn (PpeIssueItem $l): array => [
                        'name' => $names[$l->ppe_item_id],
                        'valid_until' => $l->expires_on?->toDateString(),
                    ], $lines)),
                ];
            }
        }
        $message = count($rows) === 1
            ? '1 worker still holds a valid item.'
            : count($rows).' workers still hold a valid item.';

        return response()->json(['message' => $message, 'errors' => ['still_valid' => [$message]], 'still_valid' => $rows], 422);
    }
}
