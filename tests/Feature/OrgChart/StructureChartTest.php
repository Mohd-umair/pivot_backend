<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Position;
use App\Models\Project;

const SEES_CHART = ['employees.list.view', 'org-chart.chart.view'];

beforeEach(function () {
    [$this->p1, $this->p2] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P901', 'P902'],
    );
    $this->position = fn (string $title, ?string $under = null): Position => Position::query()->updateOrCreate(
        ['title' => $title],
        $under === null ? [] : ['works_under_id' => Position::query()->where('title', $under)->value('id'), 'works_under_source' => 'manual'],
    );
    $this->person = fn (string $title, Project $project, ContractType $contract = ContractType::Staff): Employee => Employee::factory()
        ->onProject($project)->create(['position_id' => ($this->position)($title)->id, 'contract_type' => $contract]);
    $this->post = fn (string $title, Project $project, ?Employee $person = null): OrgChartMember => OrgChartMember::query()->create([
        'project_id' => $project->id, 'position_id' => ($this->position)($title)->id, 'employee_id' => $person?->id,
    ]);
    /** title => [under, people, posts, filled, vacant], in the order of the answer */
    $this->boxes = function (?Project $project = null): array {
        $boxes = collect($this->getJson('/api/v1/org-chart/structure'.($project === null ? '' : '?project='.$project->public_id))->assertOk()->json('data'));
        $titles = $boxes->pluck('title', 'id');

        return $boxes->mapWithKeys(fn (array $b): array => [
            $b['title'] => [$b['under'] === null ? null : $titles[$b['under']], $b['people'], $b['posts'], $b['filled'], $b['vacant']],
        ])->all();
    };

    ($this->position)('Project Manager');
    ($this->position)('Site Engineer', 'Project Manager');
    ($this->position)('Foreman', 'Site Engineer');
    ($this->position)('Mason', 'Foreman');
    ($this->position)('Camp Boss');

    $manager = ($this->person)('Project Manager', $this->p1);
    ($this->person)('Site Engineer', $this->p1);
    ($this->person)('Site Engineer', $this->p2);
    $gone = ($this->person)('Site Engineer', $this->p2);
    ($this->person)('Camp Boss', $this->p2);
    ($this->person)('Mason', $this->p1, ContractType::Labour); // labour: on no chart
    ($this->person)('Site Engineer', $this->p1)->update(['status' => EmployeeStatus::Left]);

    ($this->post)('Project Manager', $this->p1, $manager);
    ($this->post)('Site Engineer', $this->p1);
    ($this->post)('Site Engineer', $this->p1, $gone); // their project is P902: the post is vacant
    ($this->post)('Site Engineer', $this->p2, $gone);
    ($this->post)('Foreman', $this->p2);
});

it('gives the standard structure as a chart, counted on every project of somebody who sees them all', function () {
    $this->actingAs(userWith(SEES_CHART));

    $boxes = ($this->boxes)();
    // Each designation after the one it works under; the designations nobody on a chart has are left out.
    expect(array_keys($boxes))->toBe(['Project Manager', 'Site Engineer', 'Foreman', 'Camp Boss'])
        ->and($boxes)->toBe([
            'Project Manager' => [null, 1, 1, 1, 0],
            'Site Engineer' => ['Project Manager', 3, 3, 1, 2],
            'Foreman' => ['Site Engineer', 0, 1, 0, 1],
            'Camp Boss' => [null, 1, 0, 0, 0],
        ]);
});

it('counts only the projects whose chart the user may see', function () {
    $this->actingAs(userWith(SEES_CHART, $this->p2));

    expect(($this->boxes)())->toBe([
        'Project Manager' => [null, 0, 0, 0, 0],
        'Site Engineer' => ['Project Manager', 2, 1, 1, 0],
        'Foreman' => ['Site Engineer', 0, 1, 0, 1],
        'Camp Boss' => [null, 1, 0, 0, 0],
    ]);
    $this->getJson('/api/v1/org-chart/structure?project='.$this->p1->public_id)->assertForbidden();
});

it('counts one project when it is asked for: the sample for a chart without posts', function () {
    $empty = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P903']);
    ($this->person)('Camp Boss', $empty);
    $this->actingAs(userWith(SEES_CHART));

    expect(($this->boxes)($empty))->toBe([
        'Project Manager' => [null, 0, 0, 0, 0],
        'Site Engineer' => ['Project Manager', 0, 0, 0, 0],
        'Foreman' => ['Site Engineer', 0, 0, 0, 0],
        'Camp Boss' => [null, 1, 0, 0, 0],
    ])->and(($this->boxes)($this->p1)['Site Engineer'])->toBe(['Project Manager', 1, 2, 0, 2]);
});

it('is closed to somebody who may not see a chart', function () {
    $this->actingAs(userWith(['employees.list.view']))->getJson('/api/v1/org-chart/structure')->assertForbidden();
});
