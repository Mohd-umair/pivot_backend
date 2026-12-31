<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\WorkShift;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Project;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds posts to a chart, puts people in them, moves them, empties and removes them.
 *
 * @phpstan-type Place array{package_id?: int|null, tower_id: int|null, section_id: int|null, shift: WorkShift}
 * @phpstan-type Lines array{reports_to: string|null, leads_with?: string|null, coordinates_with?: string|null}
 * @phpstan-type Naming array{position_id: int|null, post_title: string|null}
 */
final readonly class ChartPlacement
{
    public function __construct(private OrgChart $charts) {}

    /**
     * Each person gets a post of their own, or the one person takes a vacant post that is there already.
     *
     * @param  Collection<int, Employee>  $employees
     * @param  Lines  $lines  public ids of boxes of this chart; reports_to null = top of the chart.
     *                        A key that is left out changes nothing.
     * @param  Place  $place
     * @param  bool  $withTeam  give everybody under them the same package, tower, section and shift
     * @param  OrgChartMember|null  $into  a vacant post the one person takes: it stays where it is, with everybody under it
     */
    public function place(Project $project, Collection $employees, array $lines, array $place, bool $withTeam = false, ?OrgChartMember $into = null): void
    {
        $this->change($project, function (ChartState $state) use ($project, $employees, $lines, $place, $withTeam, $into): void {
            if ($into !== null) {
                $saved = new Collection([$this->fill($state, $state->people->get($into->id) ?? $into, $employees->firstOrFail(), $lines, $place)]);
            } else {
                $rows = $state->people->filter(static fn (OrgChartMember $m): bool => $m->employee_id !== null && $employees->contains('id', $m->employee_id));
                $values = [...$this->lines($state, $lines, $rows), ...$place];
                $saved = $employees->map(fn (Employee $employee): OrgChartMember => $this->save($project, $employee, $values));
            }
            $this->settle($state, $saved, $place, $withTeam);
        });
    }

    /**
     * Adds vacant posts (several of the same at once), or changes one.
     *
     * @param  Naming  $naming  the designation of the post, and its own name if it has one
     * @param  Lines  $lines
     * @param  Place  $place
     * @return Collection<int, OrgChartMember>
     */
    public function post(Project $project, ?OrgChartMember $post, array $naming, array $lines, array $place, bool $withTeam = false, int $count = 1): Collection
    {
        return $this->change($project, function (ChartState $state) use ($project, $post, $naming, $lines, $place, $withTeam, $count): Collection {
            $rows = $state->people->filter(static fn (OrgChartMember $m): bool => $m->id === $post?->id);
            $values = [...$this->lines($state, $lines, $rows), ...$place, ...$naming];
            $posts = $post === null
                ? Collection::times($count, static fn (): OrgChartMember => new OrgChartMember(['project_id' => $project->id]))
                : new Collection([$post]);
            $posts->each(static fn (OrgChartMember $p) => $p->fill($values)->save());
            $this->settle($state, $posts, $place, $withTeam);

            return $posts;
        });
    }

    /** @param array<string, mixed> $values */
    public function save(Project $project, Employee $employee, array $values): OrgChartMember
    {
        // Somebody who was on this chart before gets the old post back.
        $member = OrgChartMember::withTrashed()->firstOrNew(['project_id' => $project->id, 'employee_id' => $employee->id]);
        $member->fill([...$values, 'is_shared' => $employee->current_project_id !== $project->id]);
        // A post made for a person is a post of their designation.
        $member->position_id ??= $employee->position_id;
        if ($member->trashed()) {
            $member->restore(); // saves the new values too
        } else {
            $member->save();
        }

        return $member;
    }

    /** The person leaves the post. The post stays vacant where it is, with everybody under it. */
    public function vacate(OrgChartMember $member): void
    {
        $member->update([
            'position_id' => $member->position_id ?? $member->employee?->position_id,
            'employee_id' => null,
            'is_shared' => false,
        ]);
    }

    /** The post goes off the chart, with whoever is in it. The people under it wait in "Not placed yet". */
    public function remove(OrgChartMember $member): void
    {
        DB::transaction(function () use ($member): void {
            // The row is kept for when they come back; its lines to others must not come back with it.
            $member->update(['leads_with_id' => null, 'coordinates_with_id' => null]);
            $member->delete();
            $this->tidy($member->project_id);
        });
    }

    /**
     * Ends what no longer holds: leading together when the two do not work under
     * the same person any more, and a line to a box that was taken off the chart.
     */
    public function tidy(int $projectId): void
    {
        $rows = OrgChartMember::query()->where('project_id', $projectId)->get()->keyBy('id');
        foreach ($rows as $member) {
            $main = $member->leads_with_id === null ? null : $rows->get($member->leads_with_id);
            $clear = [];
            if ($member->leads_with_id !== null && ($main === null || $main->id === $member->id || $main->leads_with_id !== null || $main->reports_to_id !== $member->reports_to_id)) {
                $clear['leads_with_id'] = null;
            }
            if ($member->coordinates_with_id !== null && ! $rows->has($member->coordinates_with_id)) {
                $clear['coordinates_with_id'] = null;
            }
            if ($clear !== []) {
                $member->update($clear);
            }
        }
    }

    /**
     * @template T
     *
     * @param  Closure(ChartState): T  $do
     * @return T
     */
    private function change(Project $project, Closure $do): mixed
    {
        return DB::transaction(function () use ($project, $do): mixed {
            // One change of a chart at a time: two at once could make a circle.
            Project::query()->whereKey($project->id)->lockForUpdate()->first();
            $done = $do($this->charts->state($project));
            $this->tidy($project->id);

            return $done;
        });
    }

    /**
     * The lines of the boxes that move, checked against the chart as it is.
     *
     * @param  Lines  $lines
     * @param  Collection<int, OrgChartMember>  $rows  the rows that move, by id (somebody new has none)
     * @return array{reports_to_id: int|null, leads_with_id?: int|null, coordinates_with_id?: int|null}
     */
    private function lines(ChartState $state, array $lines, Collection $rows): array
    {
        // The id of a box; the id of the employee in it is accepted too.
        $find = static fn (string $id): ?OrgChartMember => $state->placed->firstWhere('public_id', $id)
            ?? $state->placed->first(static fn (OrgChartMember $m): bool => $m->employee?->public_id === $id);
        $fail = static fn (string $field, string $message): never => throw ValidationException::withMessages([$field => $message]);

        $boss = null;
        if ($lines['reports_to'] !== null) {
            $boss = $find($lines['reports_to']);
            if ($boss === null) {
                $name = Employee::query()->withoutGlobalScopes()->where('public_id', $lines['reports_to'])->value('full_name');
                $fail('reports_to', $name === null
                    ? 'This manager is not on the chart any more. Choose somebody else.'
                    : "{$name} is not on the chart yet. Put them on it first.");
            }
            for ($up = $boss; $up !== null; $up = $up->reports_to_id === null ? null : $state->people->get($up->reports_to_id)) {
                if ($rows->has($up->id)) {
                    $fail('reports_to', $up->id === $boss->id
                        ? 'Nobody can work under themselves.'
                        : ucfirst($boss->label())." works under {$up->label()}. Choose somebody else.");
                }
            }
        }
        $values = ['reports_to_id' => $boss?->id];

        if (array_key_exists('leads_with', $lines)) {
            $main = null;
            if ($lines['leads_with'] !== null) {
                $main = $find($lines['leads_with']) ?? $fail('leads_with', 'This person is not on the chart any more. Choose somebody else.');
                $main = $state->leader($main) ?? $main; // the main one of a group that is there already
                if ($rows->has($main->id)) {
                    $fail('leads_with', 'Nobody can lead together with themselves.');
                }
                if ($main->reports_to_id !== $boss?->id) {
                    $fail('leads_with', ucfirst($main->label()).' works under somebody else. People who lead together work under the same person.');
                }
            }
            $values['leads_with_id'] = $main?->id;
        }

        if (array_key_exists('coordinates_with', $lines)) {
            $other = null;
            if ($lines['coordinates_with'] !== null) {
                $other = $find($lines['coordinates_with']) ?? $fail('coordinates_with', 'This person is not on the chart any more. Choose somebody else.');
                if ($rows->has($other->id)) {
                    $fail('coordinates_with', 'Choose somebody else for the dashed line.');
                }
            }
            $values['coordinates_with_id'] = $other?->id;
        }

        return $values;
    }

    /**
     * What follows the boxes that were saved: those who lead together with one of
     * them stay beside it, and the team gets the same place if asked for.
     *
     * @param  Collection<int, OrgChartMember>  $saved
     * @param  Place  $place
     */
    private function settle(ChartState $state, Collection $saved, array $place, bool $withTeam): void
    {
        foreach ($saved as $member) {
            OrgChartMember::query()->where('project_id', $member->project_id)->where('leads_with_id', $member->id)->whereKeyNot($member->id)->get()
                ->each(static fn (OrgChartMember $partner) => $partner->update([
                    'reports_to_id' => $member->reports_to_id,
                    // Their main one now stands beside another: they all do.
                    ...($member->leads_with_id === null ? [] : ['leads_with_id' => $member->leads_with_id]),
                ]));
            if ($withTeam) {
                $state->below($member)->each(static fn (OrgChartMember $m) => $m->update($place));
            }
        }
    }

    /**
     * The person takes the vacant post: it keeps its place, its designation and everybody under it.
     *
     * @param  Lines  $lines
     * @param  Place  $place
     */
    private function fill(ChartState $state, OrgChartMember $post, Employee $employee, array $lines, array $place): OrgChartMember
    {
        $values = [...$this->lines($state, $lines, $state->people->only([$post->id])), ...$place];

        // A person is in one post of a chart only.
        $others = OrgChartMember::withTrashed()->where('project_id', $post->project_id)->where('employee_id', $employee->id)->whereKeyNot($post->id)->get();
        foreach ($others as $old) {
            $old = $state->people->get($old->id) ?? $old;
            if (! $old->trashed() && ! $old->isVacant()) {
                if ($state->isPlaced($old)) {
                    throw ValidationException::withMessages(['people' => 'This person already has a post on the chart. Empty that post first.']);
                }
                // They waited for a place, with a team of their own: the team comes with them.
                $this->merge($old, $post);
            }
            $old->update(['employee_id' => null]);
        }
        $post->fill([...$values, 'employee_id' => $employee->id, 'is_shared' => $employee->current_project_id !== $post->project_id])->save();
        $post->setRelation('employee', $employee);

        return $post;
    }

    /** One box goes into another: its team and its lines belong to the other one now. */
    private function merge(OrgChartMember $from, OrgChartMember $into): void
    {
        foreach (['reports_to_id', 'leads_with_id', 'coordinates_with_id'] as $column) {
            OrgChartMember::query()->where('project_id', $from->project_id)->where($column, $from->id)->whereKeyNot($into->id)->get()
                ->each(static fn (OrgChartMember $m) => $m->update([$column => $into->id]));
        }
        $from->delete();
    }
}
