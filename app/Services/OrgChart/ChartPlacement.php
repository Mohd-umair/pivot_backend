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
 * Puts people and vacant posts on a chart, moves them and takes them off.
 *
 * @phpstan-type Place array{tower_id: int|null, section_id: int|null, shift: WorkShift}
 * @phpstan-type Lines array{reports_to: string|null, leads_with?: string|null, coordinates_with?: string|null}
 */
final readonly class ChartPlacement
{
    public function __construct(private OrgChart $charts) {}

    /**
     * @param  Collection<int, Employee>  $employees
     * @param  Lines  $lines  public ids of boxes of this chart; reports_to null = top of the chart.
     *                        A key that is left out changes nothing.
     * @param  Place  $place
     * @param  bool  $withTeam  give everybody under them the same tower, section and shift
     * @param  OrgChartMember|null  $into  a vacant post the one person takes, with everybody under it
     */
    public function place(Project $project, Collection $employees, array $lines, array $place, bool $withTeam = false, ?OrgChartMember $into = null): void
    {
        $this->change($project, function (ChartState $state) use ($project, $employees, $lines, $place, $withTeam, $into): void {
            $rows = $state->people->filter(static fn (OrgChartMember $m): bool => $m->id === $into?->id
                || ($m->employee_id !== null && $employees->contains('id', $m->employee_id)));
            if ($into !== null && $state->placed->contains(static fn (OrgChartMember $m): bool => $m->employee_id !== null && $employees->contains('id', $m->employee_id))) {
                throw ValidationException::withMessages(['people' => 'This person already has a place on the chart. Take them off it first.']);
            }
            $values = [...$this->lines($state, $lines, $rows), ...$place];

            $saved = $employees->map(fn (Employee $employee): OrgChartMember => $this->save($project, $employee, $values));
            if ($into !== null && $saved->isNotEmpty()) {
                $this->takeOver($into, $saved->firstOrFail());
                if ($withTeam) {
                    $state->below($into)->each(static fn (OrgChartMember $m) => $m->update($place));
                }
            }
            $this->settle($state, $saved, $place, $withTeam);
        });
    }

    /**
     * Adds a vacant post, or changes one.
     *
     * @param  Lines  $lines
     * @param  Place  $place
     */
    public function post(Project $project, ?OrgChartMember $post, string $title, array $lines, array $place, bool $withTeam = false): OrgChartMember
    {
        return $this->change($project, function (ChartState $state) use ($project, $post, $title, $lines, $place, $withTeam): OrgChartMember {
            $rows = $state->people->filter(static fn (OrgChartMember $m): bool => $m->id === $post?->id);
            $post ??= new OrgChartMember(['project_id' => $project->id]);
            $post->fill([...$this->lines($state, $lines, $rows), ...$place, 'post_title' => $title])->save();
            $this->settle($state, new Collection([$post]), $place, $withTeam);

            return $post;
        });
    }

    /** @param array<string, mixed> $values */
    public function save(Project $project, Employee $employee, array $values): OrgChartMember
    {
        // Somebody who was on this chart before gets the old row back.
        $member = OrgChartMember::withTrashed()->firstOrNew(['project_id' => $project->id, 'employee_id' => $employee->id]);
        $member->fill([...$values, 'is_shared' => $employee->current_project_id !== $project->id]);
        if ($member->trashed()) {
            $member->restore(); // saves the new values too
        } else {
            $member->save();
        }

        return $member;
    }

    /** Off the chart. The people under them wait in "Not placed yet". */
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

    /** The person takes the place of the vacant post: its team and its lines are theirs now. */
    private function takeOver(OrgChartMember $post, OrgChartMember $member): void
    {
        foreach (['reports_to_id', 'leads_with_id', 'coordinates_with_id'] as $column) {
            OrgChartMember::query()->where('project_id', $post->project_id)->where($column, $post->id)->whereKeyNot($member->id)->get()
                ->each(static fn (OrgChartMember $m) => $m->update([$column => $member->id]));
        }
        $post->delete();
    }
}
