<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectTower;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    [$this->p1, $this->p2] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P901', 'P902'],
    );
    $this->editor = userWith([...ORG_CHART], $this->p1);
    $this->person = function (string $title, ContractType $contract = ContractType::Staff, ?Project $project = null, array $over = []): Employee {
        $position = Position::query()->firstOrCreate(['title' => $title]);

        return Employee::factory()->onProject($project ?? $this->p1)->create(['position_id' => $position->id, 'contract_type' => $contract, ...$over]);
    };
    $this->put = fn (array $people, ?Employee $under = null, array $over = []) => $this->postJson('/api/v1/org-chart/members', [
        'project' => $this->p1->public_id, 'people' => array_map(fn (Employee $e): string => $e->public_id, $people),
        'reports_to' => $under?->public_id, 'tower' => null, 'section' => null, 'shift' => 'day', ...$over,
    ]);
    $this->chart = fn (?Project $p = null) => $this->getJson('/api/v1/org-chart?project='.($p ?? $this->p1)->public_id)->assertOk();
    /** name => name of the manager */
    $this->lines = function (): array {
        $members = collect(($this->chart)()->json('data.members'))->keyBy('id');

        return $members->mapWithKeys(fn (array $m): array => [$m['person']['employee_no'] => $m['reports_to'] === null ? null : $members[$m['reports_to']]['person']['employee_no']])->all();
    };
    $this->waiting = fn (?Project $p = null): array => collect(($this->chart)($p)->json('data.waiting'))->pluck('person.employee_no')->sort()->values()->all();

    // Manager, engineer, foreman and two charge hands: the usual line of a site.
    $this->pm = ($this->person)('Project Manager', over: ['employee_no' => '1']);
    $this->engineer = ($this->person)('Site Engineer', over: ['employee_no' => '2']);
    $this->foreman = ($this->person)('FOREMAN (CIVIL)', over: ['employee_no' => '3']);
    $this->hands = [
        ($this->person)('CHARGE HAND (MASON)', ContractType::Labour, over: ['employee_no' => '4']),
        ($this->person)('Charge Hand (Carpenter)', ContractType::Labour, over: ['employee_no' => '5']),
    ];
    $this->build = function (): void {
        ($this->put)([$this->pm])->assertNoContent();
        ($this->put)([$this->engineer], $this->pm)->assertNoContent();
        ($this->put)([$this->foreman], $this->engineer)->assertNoContent();
        ($this->put)($this->hands, $this->foreman)->assertNoContent();
    };
});

it('offers staff, foremen and charge hands, but no labour and nobody who left', function () {
    ($this->person)('Mason', ContractType::Labour, over: ['employee_no' => '90']);
    ($this->person)('Site Engineer', over: ['employee_no' => '91', 'status' => EmployeeStatus::Left]);
    ($this->person)('Site Engineer', project: $this->p2, over: ['employee_no' => '92']);

    $this->actingAs($this->editor);
    expect(($this->waiting)())->toBe(['1', '2', '3', '4', '5']);

    // An admin overrules the rule in both directions.
    Position::query()->where('title', 'Mason')->update(['show_on_chart' => true]);
    Position::query()->where('title', 'Site Engineer')->update(['show_on_chart' => false]);
    expect(($this->waiting)())->toBe(['1', '3', '4', '5', '90']);
});

it('draws a line from everybody to the person they work under', function () {
    $this->actingAs($this->editor);
    ($this->build)();

    expect(($this->lines)())->toBe(['1' => null, '2' => '1', '3' => '2', '4' => '3', '5' => '3'])
        ->and(($this->waiting)())->toBe([]);

    ($this->put)([$this->hands[1]], $this->engineer)->assertNoContent();
    expect(($this->lines)()['5'])->toBe('2');
});

it('follows leave, transfers and leavers by itself', function () {
    $this->actingAs($this->editor);
    ($this->build)();

    $this->engineer->update(['status' => EmployeeStatus::OnLeave]);
    expect(collect(($this->chart)()->json('data.members'))->firstWhere('person.employee_no', '2')['person']['status'])->toBe('on_leave');

    // The foreman moves to another site: his box is gone, and his two charge hands need a new manager.
    $this->foreman->update(['current_project_id' => $this->p2->id]);
    expect(($this->lines)())->toBe(['1' => null, '2' => '1'])
        ->and(($this->waiting)())->toBe(['4', '5'])
        ->and(($this->chart)()->json('data.waiting.0.was_under'))->toBe($this->foreman->full_name);

    // On the new site he waits for a place.
    $this->actingAs(userWith([...ORG_CHART], $this->p2));
    expect(($this->waiting)($this->p2))->toBe(['3']);

    // Back again: everything is as it was.
    $this->foreman->update(['current_project_id' => $this->p1->id]);
    $this->actingAs($this->editor);
    expect(($this->lines)())->toBe(['1' => null, '2' => '1', '3' => '2', '4' => '3', '5' => '3']);

    // The engineer left: only the foreman is listed, his team comes with him.
    $this->engineer->update(['status' => EmployeeStatus::Left]);
    expect(($this->lines)())->toBe(['1' => null])
        ->and(($this->chart)()->json('data.waiting.*.team'))->toBe([2])
        ->and(($this->waiting)())->toBe(['3']);
    ($this->put)([$this->foreman], $this->pm)->assertNoContent();
    expect(($this->lines)())->toBe(['1' => null, '3' => '1', '4' => '3', '5' => '3']);
});

it('takes a person off and brings their team back with them', function () {
    $this->actingAs($this->editor);
    ($this->build)();
    $id = collect(($this->chart)()->json('data.members'))->firstWhere('person.employee_no', '3')['id'];

    $this->deleteJson("/api/v1/org-chart/members/{$id}")->assertNoContent();
    expect(($this->waiting)())->toBe(['3', '4', '5']);

    ($this->put)([$this->foreman], $this->engineer)->assertNoContent();
    expect(($this->lines)())->toHaveCount(5)
        ->and(OrgChartMember::withTrashed()->count())->toBe(5);
});

it('refuses circles and managers without a place', function () {
    $this->actingAs($this->editor);
    ($this->put)([$this->engineer], $this->pm)->assertJsonValidationErrors(['reports_to' => 'not on the chart yet']);
    ($this->build)();

    ($this->put)([$this->pm], $this->hands[0])->assertJsonValidationErrors(['reports_to' => 'works under']);
    ($this->put)([$this->pm], $this->pm)->assertJsonValidationErrors(['reports_to' => 'under themselves']);
    expect(($this->lines)()['1'])->toBeNull();
});

it('gives a whole team its tower, section and shift', function () {
    $this->actingAs($this->editor);
    ($this->build)();
    $tower = $this->postJson('/api/v1/org-chart/towers', ['project' => $this->p1->public_id, 'name' => ' Tower  1 '])->assertCreated()->assertJsonPath('data.name', 'Tower 1')->json('data.id');
    $section = $this->postJson('/api/v1/org-chart/sections', ['project' => $this->p1->public_id, 'name' => 'Civil', 'colour' => 'teal'])->assertCreated()->json('data.id');

    ($this->put)([$this->engineer], $this->pm, ['tower' => $tower, 'section' => $section, 'shift' => 'night', 'with_team' => true])->assertNoContent();

    $members = collect(($this->chart)()->json('data.members'));
    expect($members->where('tower', $tower)->where('section', $section)->where('shift', 'night'))->toHaveCount(4)
        ->and($members->firstWhere('person.employee_no', '1')['tower'])->toBeNull()
        ->and($this->getJson('/api/v1/org-chart/setup?project='.$this->p1->public_id)->json('data.towers.0.people'))->toBe(4);

    $this->deleteJson("/api/v1/org-chart/towers/{$tower}")->assertStatus(422)->assertJsonPath('message', 'Tower 1 still has 4 people. Move them on the chart first.');
    ($this->put)([$this->engineer], $this->pm, ['with_team' => true])->assertNoContent();
    $this->deleteJson("/api/v1/org-chart/towers/{$tower}")->assertNoContent();
    $this->deleteJson("/api/v1/org-chart/sections/{$section}")->assertNoContent();
});

it('keeps towers per project, in their order', function () {
    $this->actingAs($this->editor);
    $body = fn (array $over = []): array => ['project' => $this->p1->public_id, 'name' => 'Tower 1', ...$over];
    $id = $this->postJson('/api/v1/org-chart/towers', $body())->assertCreated()->assertJsonPath('data.sort_order', 1)->json('data.id');
    $this->postJson('/api/v1/org-chart/towers', $body(['name' => 'Tower 2']))->assertCreated()->assertJsonPath('data.sort_order', 2);
    $this->postJson('/api/v1/org-chart/towers', $body(['name' => 'tower 1']))->assertJsonValidationErrors('name');
    $this->putJson("/api/v1/org-chart/towers/{$id}", ['name' => 'Tower 1', 'sort_order' => 9, 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    expect(($this->chart)()->json('data.towers.*.name'))->toBe(['Tower 2', 'Tower 1']);

    $this->postJson('/api/v1/org-chart/sections', $body(['name' => 'Civil', 'colour' => 'pink']))->assertJsonValidationErrors('colour');

    $other = ProjectTower::query()->create(['project_id' => $this->p2->id, 'name' => 'Tower 1']);
    $this->postJson('/api/v1/org-chart/towers', $body(['project' => $this->p2->public_id]))->assertForbidden();
    $this->putJson("/api/v1/org-chart/towers/{$other->public_id}", ['name' => 'X'])->assertForbidden();
    $this->deleteJson("/api/v1/org-chart/towers/{$other->public_id}")->assertForbidden();
    ($this->put)([$this->pm], null, ['tower' => $other->public_id])->assertJsonValidationErrors('tower');
});

it('shares a person of another project, only one the user may see', function () {
    $shared = ($this->person)('QS Manager', project: $this->p2, over: ['employee_no' => '80', 'full_name' => 'Shared Person']);
    $url = '/api/v1/org-chart/people?search=shared&project='.$this->p1->public_id;

    $this->actingAs($this->editor);
    expect($this->getJson($url)->assertOk()->json('data'))->toBe([]);
    ($this->put)([$shared])->assertJsonValidationErrors('people');

    assignRole($this->editor, makeRole(['employees.list.view'], 'Sees P902'), $this->p2);
    $this->actingAs($this->editor->fresh());
    expect($this->getJson($url)->assertOk()->json('data.*.employee_no'))->toBe(['80']);
    ($this->put)([$shared])->assertNoContent();
    ($this->chart)()->assertJsonPath('data.members.0.is_shared', true)->assertJsonPath('data.members.0.person.project.code', 'P902');
    expect($this->getJson($url)->json('data'))->toBe([]);

    // A labourer has no box, also not from here.
    $mason = ($this->person)('Mason', ContractType::Labour);
    ($this->put)([$mason])->assertJsonValidationErrors(['people' => 'not shown on charts']);
});

it('sends small photos for the people of this chart only', function () {
    Storage::fake('local');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    Storage::disk('local')->put('p.png', $png);
    $photo = fn () => StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'disk' => 'local', 'path' => 'p.png', 'mime' => 'image/png', 'size_bytes' => strlen($png)]);
    $elsewhere = ($this->person)('Site Engineer', project: $this->p2);
    foreach ([$this->pm, $elsewhere] as $e) {
        $e->forceFill(['photo_file_id' => $photo()->id])->save();
    }

    $ids = collect([$this->pm, $this->engineer, $elsewhere])->map(fn (Employee $e): string => 'people[]='.$e->public_id)->implode('&');
    $data = $this->actingAs($this->editor)->getJson("/api/v1/org-chart/photos?project={$this->p1->public_id}&{$ids}")->assertOk()->json('data');

    expect(array_keys($data))->toBe([$this->pm->public_id])
        ->and($data[$this->pm->public_id])->toStartWith('data:image/');
});

it('shows a viewer the chart, but not who is missing, and lets them change nothing', function () {
    $this->actingAs($this->editor);
    ($this->put)([$this->pm])->assertNoContent();
    $member = OrgChartMember::query()->sole();

    $this->actingAs(userWith(['org-chart.chart.view'], $this->p1));
    ($this->chart)()->assertJsonCount(1, 'data.members')->assertJsonPath('data.waiting', []);
    ($this->put)([$this->engineer], $this->pm)->assertForbidden();
    $this->deleteJson("/api/v1/org-chart/members/{$member->public_id}")->assertForbidden();
    $this->getJson('/api/v1/org-chart/list.xlsx?project='.$this->p1->public_id)->assertForbidden();
    $this->getJson('/api/v1/org-chart/setup?project='.$this->p1->public_id)->assertForbidden();
    $this->getJson('/api/v1/org-chart?project='.$this->p2->public_id)->assertForbidden();
    expect($this->getJson('/api/v1/org-chart/projects')->json('data.*.code'))->toBe(['P901']);

    // An editor of another project has no say here.
    $this->actingAs(userWith([...ORG_CHART], $this->p2));
    $this->deleteJson("/api/v1/org-chart/members/{$member->public_id}")->assertForbidden();
});

it('lets an admin of all projects choose the designations', function () {
    $mason = ($this->person)('Mason', ContractType::Labour);
    $keys = ['org-chart.designations.view', 'org-chart.designations.edit'];

    $this->actingAs(userWith($keys, $this->p1))->getJson('/api/v1/org-chart/designations')->assertForbidden(); // counts company-wide only
    $this->actingAs(userWith($keys));
    $row = fn (): array => collect($this->getJson('/api/v1/org-chart/designations')->assertOk()->json('data'))->firstWhere('title', 'Mason');
    expect($row())->toMatchArray(['people' => 1, 'shown' => 0, 'show_on_chart' => null]);

    $url = '/api/v1/org-chart/designations/'.$mason->position->public_id;
    $this->putJson($url, ['show_on_chart' => true])->assertOk();
    expect($row())->toMatchArray(['shown' => 1, 'show_on_chart' => true]);
    $this->putJson($url, ['show_on_chart' => null])->assertOk();
    expect($row()['shown'])->toBe(0);
    $this->putJson($url, [])->assertJsonValidationErrors('show_on_chart');
});
