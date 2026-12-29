<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\OrgChart;

use App\Http\Controllers\Controller;
use App\Models\Position;
use App\Models\User;
use App\Services\OrgChart\ChartPeople;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Which designations the charts of all projects show. */
final class ChartDesignationController extends Controller
{
    /** Every designation somebody has, those with the most people first. */
    public function index(Request $request, ChartPeople $people): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $count = static fn (Builder $query): array => $query->toBase()->whereNotNull('position_id')
            ->selectRaw('position_id, COUNT(*) AS n')->groupBy('position_id')->pluck('n', 'position_id')->all();
        $all = $count($people->working((int) $user->company_id));
        $shown = $count($people->chartable($people->working((int) $user->company_id)));

        return response()->json(['data' => Position::query()->whereIn('id', array_keys($all))->orderBy('title')->get()
            ->sortByDesc(static fn (Position $p): int => (int) $all[$p->id])->values()
            ->map(static fn (Position $p): array => [
                'id' => $p->public_id, 'title' => $p->title, 'show_on_chart' => $p->show_on_chart,
                'people' => (int) $all[$p->id], 'shown' => (int) ($shown[$p->id] ?? 0),
            ])]);
    }

    /** true = always, false = never, null = the app decides (staff, foremen and charge hands). */
    public function update(Request $request, Position $position): JsonResponse
    {
        $position->update($request->validate(['show_on_chart' => ['present', 'nullable', 'boolean']]));

        return response()->json(['data' => ['id' => $position->public_id, 'show_on_chart' => $position->show_on_chart]]);
    }
}
