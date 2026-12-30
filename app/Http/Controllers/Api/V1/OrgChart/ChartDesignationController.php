<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\OrgChart;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrgChart\DesignationRequest;
use App\Models\Position;
use App\Models\User;
use App\Services\OrgChart\ChartPeople;
use App\Services\OrgChart\StandardStructure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Which designations the charts of all projects show, and under which designation each one normally works. */
final class ChartDesignationController extends Controller
{
    /** Every designation in use, those with the most people first. */
    public function index(Request $request, ChartPeople $people): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = static fn (Builder $query): array => $query->toBase()->whereNotNull('position_id')
            ->selectRaw('position_id, COUNT(*) AS n')->groupBy('position_id')->pluck('n', 'position_id')->all();
        $all = $count($people->working((int) $user->company_id));
        $shown = $count($people->chartable($people->working((int) $user->company_id)));

        // One that nobody has now is listed too: a project may need it, and others may work under it.
        return response()->json(['data' => Position::query()->with('worksUnder')
            ->where(static fn (Builder $q) => $q->where('is_active', true)->orWhereIn('id', array_keys($all)))
            ->orderBy('title')->get()
            ->sortByDesc(static fn (Position $p): int => (int) ($all[$p->id] ?? 0))->values()
            ->map(static fn (Position $p): array => [
                ...self::row($p), 'people' => (int) ($all[$p->id] ?? 0), 'shown' => (int) ($shown[$p->id] ?? 0),
            ])]);
    }

    /**
     * show_on_chart: true = always, false = never, null = the app decides (staff, foremen and charge hands).
     * works_under: the designation this one normally works under (the standard structure); null = nobody.
     */
    public function update(DesignationRequest $request, Position $position, StandardStructure $structure): JsonResponse
    {
        if ($request->has('show_on_chart')) {
            $position->update(['show_on_chart' => $request->validated('show_on_chart')]);
        }
        if ($request->setsStructure()) {
            $structure->set($position, $request->under());
        }

        return response()->json(['data' => self::row($position->load('worksUnder'))]);
    }

    /** Fills in "Normally works under" from the sample chart, for every designation nobody has decided yet. */
    public function draft(Request $request, ChartPeople $people, StandardStructure $structure): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = $people->working((int) $user->company_id)->toBase()->whereNotNull('position_id')
            ->selectRaw('position_id, COUNT(*) AS n')->groupBy('position_id')->pluck('n', 'position_id')
            ->map(static fn (mixed $n): int => (int) $n)->all();

        return response()->json(['data' => ['filled' => $structure->draft($count)]]);
    }

    /** @return array{id: string, title: string, show_on_chart: bool|null, works_under: array{id: string, title: string}|null, works_under_source: string|null} */
    private static function row(Position $position): array
    {
        $under = $position->worksUnder;

        return [
            'id' => $position->public_id, 'title' => $position->title, 'show_on_chart' => $position->show_on_chart,
            'works_under' => $under === null ? null : ['id' => $under->public_id, 'title' => $under->title],
            'works_under_source' => $position->works_under_source,
        ];
    }
}
