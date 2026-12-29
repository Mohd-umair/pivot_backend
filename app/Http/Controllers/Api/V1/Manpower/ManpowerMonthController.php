<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Exceptions\DomainRuleViolation;
use App\Exports\ManpowerMonthExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\MonthRequest;
use App\Http\Resources\ProjectResource;
use App\Models\ManpowerMonth;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\Manpower\MonthRecord;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The manpower record of a month: seen with manpower.view, confirmed and opened again with manpower.month. */
final class ManpowerMonthController extends Controller
{
    public function __construct(private readonly MonthRecord $months) {}

    public function options(Request $request, ManpowerAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => [
            'projects' => ProjectResource::collection($access->projects($user, ManpowerAccess::VIEW)->orderByDesc('is_head_office')->orderBy('code')->get()),
            // Projects whose months the user may confirm.
            'confirm' => $access->projects($user, ManpowerAccess::MONTH)->pluck('public_id'),
        ]]);
    }

    public function show(MonthRequest $request): JsonResponse
    {
        $project = $request->project();
        $confirmed = $this->months->confirmed($project, $request->month());
        $live = $this->months->build($project, $request->month());
        $record = $confirmed->record ?? $live;

        return response()->json(['data' => [
            'over' => $request->month() < substr(BusinessDate::today(), 0, 7),
            'confirmation' => $confirmed === null ? null : [
                'by' => $confirmed->author?->name, 'at' => $confirmed->created_at->toIso8601String(), 'note' => $confirmed->note,
                // Punches and ERP times can still arrive after the confirmation.
                'now' => [$live['own'], $live['supplier']] == [$record['own'], $record['supplier']] ? null : ['own' => $live['own'], 'supplier' => $live['supplier']],
            ],
            'reopened' => ManpowerMonth::query()->where('project_id', $project->id)->where('month', $request->month())->whereNotNull('reopened_at')
                ->with(['author', 'reopener'])->latest('id')->get(['id', 'created_by', 'created_at', 'reopened_at', 'reopened_by', 'reopen_reason'])
                ->map(static fn (ManpowerMonth $m): array => [
                    'confirmed_by' => $m->author?->name, 'confirmed_at' => $m->created_at->toIso8601String(),
                    'by' => $m->reopener?->name, 'at' => $m->reopened_at?->toIso8601String(), 'reason' => $m->reopen_reason,
                ]),
            ...Arr::except($record, ['people', 'suppliers']),
            'suppliers' => array_map(static fn (array $s): array => Arr::except($s, 'people'), $record['suppliers']),
        ]]);
    }

    public function confirm(MonthRequest $request): JsonResponse
    {
        if (! $this->months->confirm($request->project(), $request->month(), [(int) $request->validated('man_days'), (int) $request->validated('minutes')], $request->validated('note'))) {
            throw ValidationException::withMessages(['man_days' => 'The numbers have changed since you opened the page. Check them again.']);
        }

        return $this->show($request);
    }

    public function reopen(MonthRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $confirmed = $this->months->confirmed($request->project(), $request->month()) ?? throw new DomainRuleViolation('This month is not confirmed.');
        $this->months->reopen($confirmed, $user, (string) $request->validated('reason'));

        return $this->show($request);
    }

    /** The final report: only from a confirmed month. */
    public function export(MonthRequest $request): BinaryFileResponse
    {
        $project = $request->project();
        $confirmed = $this->months->confirmed($project, $request->month()) ?? throw new DomainRuleViolation('The final report can be made only after the month is confirmed.');

        return Excel::download(new ManpowerMonthExport($project, $confirmed), 'monthly-manpower-'.Str::slug($project->code)."-{$request->month()}.xlsx");
    }
}
