<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\OrgChart;

use App\Exports\OrgChartExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrgChart\CandidatesRequest;
use App\Http\Requests\OrgChart\FindPeopleRequest;
use App\Http\Requests\OrgChart\ImportChartRequest;
use App\Http\Requests\OrgChart\PlaceRequest;
use App\Http\Requests\OrgChart\PostRequest;
use App\Http\Requests\OrgChart\StructureRequest;
use App\Http\Requests\OrgChart\ViewChartRequest;
use App\Http\Resources\OrgChart\PackageResource;
use App\Http\Resources\OrgChart\PersonResource;
use App\Http\Resources\OrgChart\SectionResource;
use App\Http\Resources\OrgChart\TowerResource;
use App\Http\Resources\ProjectResource;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Position;
use App\Models\Project;
use App\Models\User;
use App\Services\Employees\SmallPhotos;
use App\Services\Manpower\ManpowerAccess;
use App\Services\OrgChart\ChartCandidates;
use App\Services\OrgChart\ChartPeople;
use App\Services\OrgChart\ChartPlacement;
use App\Services\OrgChart\ChartState;
use App\Services\OrgChart\OrgChart;
use App\Services\OrgChart\OrgChartImport;
use App\Services\OrgChart\StructureChart;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The organisation chart of one project, on the projects where the user holds org-chart.chart. */
final class OrgChartController extends Controller
{
    public function __construct(private readonly OrgChart $charts, private readonly ManpowerAccess $access) {}

    /** The projects with a chart the user may open. */
    public function projects(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return ProjectResource::collection($this->access->projects($user, 'org-chart.chart.view')->orderBy('code')->get());
    }

    /**
     * The standard structure as a chart of designations, for reading only. Without a project the
     * people and posts are counted on every project whose chart the user may see; with one, on it alone.
     */
    public function structure(StructureRequest $request, StructureChart $structure): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $structure->boxes((int) $user->company_id, $request->projectIds($this->access))]);
    }

    public function show(ViewChartRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = $request->project();
        $state = $this->charts->state($project);
        $placed = $state->placed;
        $mayEdit = $this->access->can($user, 'org-chart.chart.edit', $project->id);

        return response()->json(['data' => [
            'project' => new ProjectResource($project),
            'packages' => PackageResource::collection($this->charts->packages($project)),
            'towers' => TowerResource::collection($this->charts->towers($project)),
            'sections' => SectionResource::collection($this->charts->sections($project)),
            'members' => $placed->map(fn (OrgChartMember $m): array => [
                ...$this->box($m),
                'reports_to' => $m->reports_to_id === null ? null : $placed->get($m->reports_to_id)?->public_id,
                'leads_with' => $state->leader($m)?->public_id,
                'coordinates_with' => $state->coordinator($m)?->public_id,
                'is_shared' => $m->holder() !== null && $m->holder()->current_project_id !== $project->id,
            ])->values(),
            // Only those who can do something about it see who is missing.
            'waiting' => $mayEdit ? $this->waiting($project, $state) : [],
        ]]);
    }

    /** Small photos, asked for in parts after the chart is on the screen. */
    public function photos(ViewChartRequest $request, ChartPeople $people, SmallPhotos $photos): JsonResponse
    {
        $project = $request->project();
        /** @var User $user */
        $user = $request->user();
        // The people of this chart. Somebody who may choose from the whole company sees those faces too.
        $everybody = $this->access->can($user, 'org-chart.candidates.view', $project->id) && $this->access->can($user, 'org-chart.chart.edit', $project->id);
        $found = $people->working($project->company_id)->with('photo')->whereIn('public_id', $request->people())
            ->when(! $everybody, static fn (Builder $all) => $all->where(static fn (Builder $q) => $q->where('current_project_id', $project->id)
                ->orWhereIn('id', OrgChartMember::query()->where('project_id', $project->id)->where('is_shared', true)->select('employee_id'))))
            ->get();

        return response()->json(
            ['data' => (object) $photos->of($found)],
            200,
            ['Cache-Control' => 'no-store, private'],
        );
    }

    /** People of other projects who can be added here too: only those the user sees in the list of employees. */
    public function people(FindPeopleRequest $request, ChartPeople $people): AnonymousResourceCollection
    {
        $project = $request->project();
        $like = $request->likePattern();
        $here = $this->charts->state($project)->employeeIds();

        return PersonResource::collection(
            $people->chartable($people->working($project->company_id))
                ->whereIn('id', Employee::query()->select('id'))
                ->where(static fn (Builder $q) => $q->whereNull('current_project_id')->orWhere('current_project_id', '!=', $project->id))
                ->whereNotIn('id', $here)
                ->where(static fn (Builder $q) => $q->where('employee_no', 'like', $like)->orWhere('full_name', 'like', $like))
                ->with(['position', 'currentProject'])->orderBy('full_name')->limit(20)->get()
        );
    }

    /**
     * Who could take a vacant post: people of the whole company with its designation, with the
     * project each is on now and the post they hold on a chart. Those of this project come first.
     */
    public function candidates(CandidatesRequest $request, ChartCandidates $candidates): JsonResponse
    {
        $found = $candidates->of($request->project(), $request->vacantPost(), $request->likePattern(), $request->boolean('others'));

        return response()->json(['data' => [
            'people' => $found['people']->map(static fn (Employee $e): array => [
                ...(new PersonResource($e))->resolve($request),
                'group' => $found['groups'][$e->id],
                'holds' => $found['holds'][$e->id] ?? [],
            ]),
            'total' => $found['total'],
        ]]);
    }

    public function place(PlaceRequest $request, ChartPlacement $placement): Response
    {
        $placement->place($request->project(), $request->people(), $request->lines(), $request->place(), $request->boolean('with_team'), $request->vacantPost());

        return response()->noContent();
    }

    /** The designations a post can have. */
    public function positions(): JsonResponse
    {
        return response()->json(['data' => Position::query()->where('is_active', true)->orderBy('title')->get(['public_id', 'title'])
            ->map(static fn (Position $p): array => ['id' => $p->public_id, 'title' => $p->title])]);
    }

    /** Vacant posts: boxes with a designation, until somebody is put in them. `count` adds several of the same. */
    public function storePost(PostRequest $request, ChartPlacement $placement): JsonResponse
    {
        $posts = $placement->post($request->project(), null, $request->naming(), $request->lines(), $request->place(), count: $request->count());

        return response()->json(['data' => ['id' => $posts->firstOrFail()->public_id, 'ids' => $posts->pluck('public_id')]], 201);
    }

    public function updatePost(PostRequest $request, OrgChartMember $member, ChartPlacement $placement): Response
    {
        $placement->post($request->project(), $member, $request->naming(), $request->lines(), $request->place(), $request->boolean('with_team'));

        return response()->noContent();
    }

    /** The person leaves the post; the post stays on the chart, vacant. */
    public function vacate(Request $request, OrgChartMember $member, ChartPlacement $placement): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->can($user, 'org-chart.chart.edit', $member->project_id), 403);
        $placement->vacate($member);

        return response()->noContent();
    }

    public function remove(Request $request, OrgChartMember $member, ChartPlacement $placement): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->can($user, 'org-chart.chart.edit', $member->project_id), 403);
        $placement->remove($member);

        return response()->noContent();
    }

    public function import(ImportChartRequest $request, OrgChartImport $import): JsonResponse
    {
        return response()->json(['data' => $import->run($request->project(), (string) $request->upload()->getRealPath(), $request->boolean('save'))]);
    }

    /** The people of the project with their managers, ready to fill in and upload. */
    public function template(ImportChartRequest $request): BinaryFileResponse
    {
        $project = $request->project();

        return Excel::download(new OrgChartExport($project, $this->charts), "organisation-chart-{$project->code}.xlsx");
    }

    /** @return list<array<string, mixed>> */
    private function waiting(Project $project, ChartState $state): array
    {
        $lost = new Collection($state->waiting()->all());
        $lost->load(['manager.employee', 'manager.position']);

        return [
            ...$lost->map(fn (OrgChartMember $m): array => [
                ...$this->box($m),
                'team' => $state->below($m)->count(),
                // Why they lost their place.
                'was_under' => $m->manager?->holder()->full_name ?? $m->manager?->title(),
            ])->values()->all(),
            ...$this->charts->newcomers($project, $state)->map(static fn (Employee $e): array => [
                'id' => null, 'person' => new PersonResource($e), 'post' => null, 'post_name' => null, 'position' => null, 'was' => null,
                'team' => 0, 'was_under' => null, 'package' => null, 'tower' => null, 'section' => null, 'shift' => 'day',
            ])->values()->all(),
        ];
    }

    /**
     * What every box says about itself.
     *
     * @return array<string, mixed>
     */
    private function box(OrgChartMember $m): array
    {
        $person = $m->holder();

        return [
            'id' => $m->public_id,
            'person' => $person === null ? null : new PersonResource($person),
            // A vacant post: nobody in it, only what it is called.
            'post' => $person === null ? $m->title() : null,
            'post_name' => $m->post_title,
            // The designation of the post, filled or not.
            'position' => $m->position === null ? null : ['id' => $m->position->public_id, 'title' => $m->position->title],
            // Whose post it was, when they left the project or the company.
            'was' => $m->former()?->full_name,
            'package' => $m->package?->public_id,
            'tower' => $m->tower?->public_id,
            'section' => $m->section?->public_id,
            'shift' => $m->shift->value,
        ];
    }
}
