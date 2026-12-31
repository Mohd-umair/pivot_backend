<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
    /** number of the person (or the name of a vacant post) => the same of the box above */
    $this->lines = function (): array {
        $members = collect(($this->chart)()->json('data.members'))->keyBy('id');
        $name = fn (array $m): string => $m['person']['employee_no'] ?? $m['post'];

        return $members->mapWithKeys(fn (array $m): array => [$name($m) => $m['reports_to'] === null ? null : $name($members[$m['reports_to']])])->all();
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

    // The foreman moves to another site: his post stays, vacant, and his two charge hands stay under it.
    $this->foreman->update(['current_project_id' => $this->p2->id]);
    expect(($this->lines)())->toBe(['1' => null, '2' => '1', 'FOREMAN (CIVIL)' => '2', '4' => 'FOREMAN (CIVIL)', '5' => 'FOREMAN (CIVIL)'])
        ->and(($this->waiting)())->toBe([])
        ->and(collect(($this->chart)()->json('data.members'))->firstWhere('post', 'FOREMAN (CIVIL)'))
        ->toMatchArray(['person' => null, 'was' => $this->foreman->full_name, 'is_shared' => false]);

    // On the new site he waits for a place.
    $this->actingAs(userWith([...ORG_CHART], $this->p2));
    expect(($this->waiting)($this->p2))->toBe(['3']);

    // Back again before anybody else got the post: he is in it again.
    $this->foreman->update(['current_project_id' => $this->p1->id]);
    $this->actingAs($this->editor);
    expect(($this->lines)())->toBe(['1' => null, '2' => '1', '3' => '2', '4' => '3', '5' => '3']);

    // The engineer left the company: the post is vacant, the foreman and his team stay under it.
    $this->engineer->update(['status' => EmployeeStatus::Left]);
    expect(($this->lines)())->toBe(['1' => null, 'Site Engineer' => '1', '3' => 'Site Engineer', '4' => '3', '5' => '3'])
        ->and(($this->waiting)())->toBe([]);

    // Somebody new gets the post, with everybody under it.
    $post = collect(($this->chart)()->json('data.members'))->firstWhere('post', 'Site Engineer')['id'];
    $new = ($this->person)('Site Engineer', over: ['employee_no' => '6']);
    expect(($this->waiting)())->toBe(['6']);
    ($this->put)([$new], $this->pm, ['post' => $post])->assertNoContent();
    expect(($this->lines)())->toBe(['1' => null, '6' => '1', '3' => '6', '4' => '3', '5' => '3'])
        ->and(($this->waiting)())->toBe([])
        ->and(OrgChartMember::query()->count())->toBe(5);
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

it('keeps packages per project, with the towers that are part of each', function () {
    $this->actingAs($this->editor);
    $body = fn (array $over = []): array => ['project' => $this->p1->public_id, 'name' => 'Tower 1', ...$over];
    $t1 = $this->postJson('/api/v1/org-chart/towers', $body())->assertCreated()->assertJsonPath('data.package', null)->json('data.id');
    $t2 = $this->postJson('/api/v1/org-chart/towers', $body(['name' => 'Retail blocks']))->json('data.id');
    $t3 = $this->postJson('/api/v1/org-chart/towers', $body(['name' => 'Cooling plant']))->json('data.id');

    // A package can be made with its towers ticked, and a tower can name its package.
    $north = $this->postJson('/api/v1/org-chart/packages', $body(['name' => ' Package  T1 ', 'towers' => [$t1]]))
        ->assertCreated()->assertJsonPath('data.name', 'Package T1')->assertJsonPath('data.sort_order', 1)->json('data.id');
    $low = $this->postJson('/api/v1/org-chart/packages', $body(['name' => 'GF to B5']))->assertCreated()->assertJsonPath('data.sort_order', 2)->json('data.id');
    $this->postJson('/api/v1/org-chart/packages', $body(['name' => 'package t1']))->assertJsonValidationErrors('name');
    $this->putJson("/api/v1/org-chart/towers/{$t2}", ['name' => 'Retail blocks', 'package' => $low])->assertOk()->assertJsonPath('data.package', $low);
    $this->postJson('/api/v1/org-chart/towers', $body(['name' => 'Basements', 'package' => $low]))->assertCreated()->assertJsonPath('data.package', $low);
    // Saving a tower without saying its package leaves it where it is.
    $this->putJson("/api/v1/org-chart/towers/{$t2}", ['name' => 'Retail blocks', 'is_active' => true])->assertOk()->assertJsonPath('data.package', $low);

    $setup = fn (): array => $this->getJson('/api/v1/org-chart/setup?project='.$this->p1->public_id)->assertOk()->json('data');
    expect(collect($setup()['packages'])->map(fn (array $p): array => [$p['name'], $p['towers'], $p['people']])->all())->toBe([['Package T1', 1, 0], ['GF to B5', 2, 0]])
        ->and(collect($setup()['towers'])->pluck('package', 'name')->all())->toBe(['Tower 1' => $north, 'Retail blocks' => $low, 'Cooling plant' => null, 'Basements' => $low])
        ->and(($this->chart)()->json('data.packages.*.name'))->toBe(['Package T1', 'GF to B5']);

    // The ticked towers are the towers of the package: one that is left out goes out of it.
    $this->putJson("/api/v1/org-chart/packages/{$low}", ['name' => 'GF to B5', 'towers' => [$t2, $t3], 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
    expect(collect($setup()['towers'])->pluck('package', 'name')->all())->toBe(['Tower 1' => $north, 'Retail blocks' => $low, 'Cooling plant' => $low, 'Basements' => null]);
    $this->putJson("/api/v1/org-chart/towers/{$t3}", ['name' => 'Cooling plant', 'package' => null])->assertOk()->assertJsonPath('data.package', null);

    $this->deleteJson("/api/v1/org-chart/packages/{$low}")->assertStatus(422)->assertJsonPath('message', 'GF to B5 still has 1 tower. Take them out of the package first.');
    $this->putJson("/api/v1/org-chart/packages/{$low}", ['name' => 'GF to B5', 'towers' => []])->assertOk();
    $this->deleteJson("/api/v1/org-chart/packages/{$low}")->assertNoContent();

    // Only of the user's own projects, and only towers and packages of the same project.
    $other = ProjectPackage::query()->create(['project_id' => $this->p2->id, 'name' => 'Elsewhere']);
    $tower = ProjectTower::query()->create(['project_id' => $this->p2->id, 'name' => 'Far tower']);
    $this->postJson('/api/v1/org-chart/packages', $body(['project' => $this->p2->public_id]))->assertForbidden();
    $this->putJson("/api/v1/org-chart/packages/{$other->public_id}", ['name' => 'X'])->assertForbidden();
    $this->deleteJson("/api/v1/org-chart/packages/{$other->public_id}")->assertForbidden();
    $this->putJson("/api/v1/org-chart/towers/{$t1}", ['name' => 'Tower 1', 'package' => $other->public_id])->assertJsonValidationErrors('package');
    $this->putJson("/api/v1/org-chart/packages/{$north}", ['name' => 'Package T1', 'towers' => [$tower->public_id]])->assertJsonValidationErrors('towers');
});

it('puts a post in the package of its tower, or in a package of its own without a tower', function () {
    $this->actingAs($this->editor);
    ($this->build)();
    $body = fn (array $over = []): array => ['project' => $this->p1->public_id, ...$over];
    $north = $this->postJson('/api/v1/org-chart/packages', $body(['name' => 'North']))->json('data.id');
    $south = $this->postJson('/api/v1/org-chart/packages', $body(['name' => 'South']))->json('data.id');
    $tower = $this->postJson('/api/v1/org-chart/towers', $body(['name' => 'Tower 1', 'package' => $north]))->json('data.id');
    $package = fn (string $no): ?string => collect(($this->chart)()->json('data.members'))->firstWhere('person.employee_no', $no)['package'];

    // In a tower: the package of the tower, whatever the request says. The team follows.
    ($this->put)([$this->engineer], $this->pm, ['tower' => $tower, 'package' => $south, 'with_team' => true])->assertNoContent();
    expect([$package('1'), $package('2'), $package('3'), $package('5')])->toBe([null, $north, $north, $north]);
    // Without a tower: the package that was chosen; left out, the package stays.
    ($this->put)([$this->pm], null, ['package' => $south])->assertNoContent();
    ($this->put)([$this->pm])->assertNoContent();
    expect($package('1'))->toBe($south);
    ($this->put)([$this->pm], null, ['package' => null])->assertNoContent();
    expect($package('1'))->toBeNull();
    ($this->put)([$this->pm], null, ['package' => ProjectPackage::query()->create(['project_id' => $this->p2->id, 'name' => 'Far'])->public_id])->assertJsonValidationErrors('package');

    // A vacant post has a package too.
    $post = $this->postJson('/api/v1/org-chart/posts', $body(['title' => 'Planner', 'reports_to' => $this->pm->public_id, 'tower' => null, 'section' => null, 'shift' => 'day', 'package' => $south]))->assertCreated()->json('data.id');
    expect(collect(($this->chart)()->json('data.members'))->firstWhere('id', $post)['package'])->toBe($south);
    expect(collect($this->getJson('/api/v1/org-chart/setup?project='.$this->p1->public_id)->json('data.packages'))->pluck('people', 'name')->all())->toBe(['North' => 4, 'South' => 0]);

    // The tower moves to another package: its posts move with it. Out of every package: they have none.
    $this->putJson("/api/v1/org-chart/towers/{$tower}", ['name' => 'Tower 1', 'package' => $south])->assertOk();
    expect([$package('2'), $package('4')])->toBe([$south, $south]);
    $this->deleteJson("/api/v1/org-chart/packages/{$south}")->assertStatus(422)->assertJsonPath('message', 'South still has 1 tower. Take them out of the package first.');
    $this->putJson("/api/v1/org-chart/packages/{$south}", ['name' => 'South', 'towers' => []])->assertOk();
    expect([$package('2'), $package('4')])->toBe([null, null]);
    // Only the vacant post is left in it.
    $this->deleteJson("/api/v1/org-chart/packages/{$south}")->assertStatus(422)->assertJsonPath('message', 'South still has 1 vacant post. Move them on the chart first.');
    $this->deleteJson("/api/v1/org-chart/packages/{$north}")->assertNoContent();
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

/** The id of the box of an employee number, or of a vacant post by its title. */
function chartBox(Project $project, string $what): ?string
{
    return OrgChartMember::query()->where('project_id', $project->id)
        ->where(fn ($q) => $q->where('post_title', $what)->orWhereRelation('employee', 'employee_no', $what))->value('public_id');
}

it('keeps a vacant post as a box, until somebody takes it with the team under it', function () {
    $this->actingAs($this->editor);
    ($this->put)([$this->pm])->assertNoContent();
    $body = fn (array $over = []): array => [
        'project' => $this->p1->public_id, 'title' => ' Site  Engineer ', 'reports_to' => chartBox($this->p1, '1'),
        'tower' => null, 'section' => null, 'shift' => 'day', ...$over,
    ];

    $post = $this->postJson('/api/v1/org-chart/posts', $body())->assertCreated()->json('data.id');
    ($this->put)([$this->foreman], null, ['reports_to' => $post])->assertNoContent();
    ($this->put)($this->hands, $this->foreman)->assertNoContent();

    $box = collect(($this->chart)()->json('data.members'))->firstWhere('id', $post);
    expect($box)->toMatchArray(['person' => null, 'post' => 'Site Engineer', 'reports_to' => chartBox($this->p1, '1'), 'is_shared' => false])
        ->and(($this->waiting)())->toBe(['2']) // the post is nobody who waits
        ->and($this->getJson('/api/v1/org-chart/people?search=engineer&project='.$this->p1->public_id)->assertOk()->json('data'))->toBe([]);

    // A post is moved and renamed like a person, but never under its own team.
    $this->putJson("/api/v1/org-chart/posts/{$post}", $body(['title' => 'Senior Site Engineer']))->assertNoContent();
    $this->putJson("/api/v1/org-chart/posts/{$post}", $body(['reports_to' => chartBox($this->p1, '4')]))->assertJsonValidationErrors(['reports_to' => 'works under the vacant post Senior Site Engineer']);
    $this->postJson('/api/v1/org-chart/posts', $body(['title' => ' ']))->assertJsonValidationErrors(['title' => 'Choose the position of the post']);
    $this->putJson('/api/v1/org-chart/posts/'.chartBox($this->p1, '3'), $body())->assertForbidden(); // the box of a person
    $this->actingAs(userWith(['org-chart.chart.view'], $this->p1))->postJson('/api/v1/org-chart/posts', $body())->assertForbidden();

    // Its manager is taken off: the post waits with its team, and comes back with it.
    $this->actingAs($this->editor);
    $this->deleteJson('/api/v1/org-chart/members/'.chartBox($this->p1, '1'))->assertNoContent();
    expect(collect(($this->chart)()->json('data.waiting'))->firstWhere('id', $post))->toMatchArray(['person' => null, 'post' => 'Senior Site Engineer', 'team' => 3]);
    ($this->put)([$this->pm])->assertNoContent();

    // The engineer takes the post: it stays where it is, and the foreman works under him now.
    ($this->put)([$this->engineer, $this->pm], $this->pm, ['post' => $post])->assertJsonValidationErrors('people');
    ($this->put)([$this->foreman], $this->pm, ['post' => $post])->assertJsonValidationErrors(['people' => 'already has a post']);
    ($this->put)([$this->engineer], $this->pm, ['post' => $post])->assertNoContent();
    expect(($this->lines)())->toBe(['1' => null, '2' => '1', '3' => '2', '4' => '3', '5' => '3'])
        ->and(chartBox($this->p1, '2'))->toBe($post)
        ->and(OrgChartMember::query()->whereNull('employee_id')->count())->toBe(0);
    ($this->put)([$this->hands[0]], $this->foreman, ['post' => $post])->assertJsonValidationErrors('post'); // somebody is in it

    // The engineer is taken out of the post: the post stays, vacant, with the team under it.
    $this->actingAs(userWith(['org-chart.chart.view'], $this->p1))->deleteJson("/api/v1/org-chart/members/{$post}/person")->assertForbidden();
    $this->actingAs($this->editor)->deleteJson("/api/v1/org-chart/members/{$post}/person")->assertNoContent();
    expect(($this->lines)())->toBe(['1' => null, 'Senior Site Engineer' => '1', '3' => 'Senior Site Engineer', '4' => '3', '5' => '3'])
        ->and(($this->waiting)())->toBe(['2'])
        ->and(collect(($this->chart)()->json('data.members'))->firstWhere('id', $post))->toMatchArray(['person' => null, 'was' => null]);
});

it('makes the chart of the posts a project needs first, and fills them afterwards', function () {
    $this->actingAs($this->editor);
    ($this->put)([$this->pm])->assertNoContent();
    $foreman = Position::query()->where('title', 'FOREMAN (CIVIL)')->sole();
    $body = fn (array $over = []): array => [
        'project' => $this->p1->public_id, 'position' => $foreman->public_id, 'reports_to' => chartBox($this->p1, '1'),
        'tower' => null, 'section' => null, 'shift' => 'day', ...$over,
    ];

    // The designation comes from the list of positions.
    expect($this->getJson('/api/v1/org-chart/positions')->assertOk()->json('data'))->toContain(['id' => $foreman->public_id, 'title' => 'FOREMAN (CIVIL)']);
    $this->postJson('/api/v1/org-chart/posts', $body(['position' => (string) Str::ulid()]))->assertJsonValidationErrors(['position' => 'Choose a position from the list']);
    $this->postJson('/api/v1/org-chart/posts', $body(['position' => null]))->assertJsonValidationErrors(['title' => 'Choose the position of the post']);
    $this->postJson('/api/v1/org-chart/posts', $body(['count' => 51]))->assertJsonValidationErrors(['count' => 'up to 50']);

    // Three foremen are needed: three posts at once.
    $ids = $this->postJson('/api/v1/org-chart/posts', $body(['count' => 3]))->assertCreated()->json('data.ids');
    $posts = collect(($this->chart)()->json('data.members'))->whereIn('id', $ids)->values();
    expect($ids)->toHaveCount(3)
        ->and($posts->pluck('post')->all())->toBe(['FOREMAN (CIVIL)', 'FOREMAN (CIVIL)', 'FOREMAN (CIVIL)'])
        ->and($posts[0])->toMatchArray(['person' => null, 'post_name' => null, 'position' => ['id' => $foreman->public_id, 'title' => 'FOREMAN (CIVIL)'], 'reports_to' => chartBox($this->p1, '1')])
        // Somebody who is put on the chart by name gets a post of their own designation.
        ->and(collect(($this->chart)()->json('data.members'))->firstWhere('person.employee_no', '1')['position']['title'])->toBe('Project Manager');

    // A post can have an own name beside its designation.
    $this->putJson("/api/v1/org-chart/posts/{$ids[2]}", $body(['title' => 'Foreman Tower A']))->assertNoContent();
    expect(collect(($this->chart)()->json('data.members'))->firstWhere('id', $ids[2]))->toMatchArray(['post' => 'Foreman Tower A', 'post_name' => 'Foreman Tower A', 'position' => ['id' => $foreman->public_id, 'title' => 'FOREMAN (CIVIL)']]);

    // The foreman takes the first post. The post keeps its designation, whoever is in it.
    ($this->put)([$this->foreman], $this->pm, ['post' => $ids[0]])->assertNoContent();
    ($this->put)($this->hands, $this->foreman)->assertNoContent();
    expect(chartBox($this->p1, '3'))->toBe($ids[0])
        ->and(collect(($this->chart)()->json('data.members'))->where('person', null)->count())->toBe(2)
        ->and(collect(($this->chart)()->json('data.members'))->firstWhere('id', $ids[0])['position']['title'])->toBe('FOREMAN (CIVIL)');

    // A position that is switched off cannot be chosen any more.
    $foreman->update(['is_active' => false]);
    $this->postJson('/api/v1/org-chart/posts', $body())->assertJsonValidationErrors('position');
});

it('lets somebody who waits with a team take a vacant post, and the team comes along', function () {
    $this->actingAs($this->editor);
    ($this->build)();
    $this->deleteJson('/api/v1/org-chart/members/'.chartBox($this->p1, '2'))->assertNoContent(); // the post of the engineer is removed
    expect(($this->waiting)())->toBe(['2', '3']);

    $post = $this->postJson('/api/v1/org-chart/posts', [
        'project' => $this->p1->public_id, 'title' => 'Senior Foreman', 'reports_to' => chartBox($this->p1, '1'), 'tower' => null, 'section' => null, 'shift' => 'day',
    ])->assertCreated()->json('data.id');
    ($this->put)([$this->foreman], $this->pm, ['post' => $post])->assertNoContent();

    expect(($this->lines)())->toBe(['1' => null, '4' => '3', '5' => '3', '3' => '1'])
        ->and(($this->waiting)())->toBe(['2'])
        ->and(chartBox($this->p1, '3'))->toBe($post);
});

it('lets people lead a team together while they work under the same person', function () {
    $this->actingAs($this->editor);
    ($this->build)();
    $second = ($this->person)('Site Engineer', over: ['employee_no' => '6']);
    $third = ($this->person)('Site Engineer', over: ['employee_no' => '7']);
    $box = fn (string $no): string => chartBox($this->p1, $no);
    $leads = fn (): array => collect(($this->chart)()->json('data.members'))->mapWithKeys(fn (array $m): array => [$m['person']['employee_no'] => $m['leads_with']])->filter()->all();

    ($this->put)([$second], $this->pm, ['leads_with' => $box('2')])->assertNoContent();
    // Beside somebody of a group means beside its main one.
    ($this->put)([$third], $this->pm, ['leads_with' => $box('6')])->assertNoContent();
    expect($leads())->toBe(['6' => $box('2'), '7' => $box('2')]);

    ($this->put)([$third], $this->foreman, ['leads_with' => $box('2')])->assertJsonValidationErrors(['leads_with' => 'work under the same person']);
    ($this->put)([$this->engineer], $this->pm, ['leads_with' => $box('6')])->assertJsonValidationErrors(['leads_with' => 'themselves']);

    // Without the key nothing changes. The main one moves: the others stay beside him.
    ($this->put)([$second], $this->pm)->assertNoContent();
    $top = ($this->person)('Project Director', over: ['employee_no' => '8']);
    ($this->put)([$top])->assertNoContent();
    ($this->put)([$this->engineer], $top)->assertNoContent();
    expect($leads())->toHaveCount(2)
        ->and(($this->lines)())->toMatchArray(['2' => '8', '6' => '8', '7' => '8', '3' => '2']);

    // One of them gets another manager: only he leaves the group. The main one is taken off: it ends.
    ($this->put)([$third], $this->pm)->assertNoContent();
    expect($leads())->toBe(['6' => $box('2')]);
    $this->deleteJson('/api/v1/org-chart/members/'.$box('2'))->assertNoContent();
    expect($leads())->toBe([])
        ->and(OrgChartMember::query()->whereNotNull('leads_with_id')->count())->toBe(0);
});

it('draws a dashed line to a second person, while both are on the chart', function () {
    $this->actingAs($this->editor);
    ($this->build)();
    $box = fn (string $no): string => chartBox($this->p1, $no);
    $line = fn (string $no): ?string => collect(($this->chart)()->json('data.members'))->firstWhere('person.employee_no', $no)['coordinates_with'];

    ($this->put)([$this->hands[0]], $this->foreman, ['coordinates_with' => $box('5')])->assertNoContent();
    expect($line('4'))->toBe($box('5'))->and($line('5'))->toBeNull();
    ($this->put)([$this->hands[0]], $this->foreman, ['coordinates_with' => $box('4')])->assertJsonValidationErrors('coordinates_with');
    ($this->put)([$this->hands[0]], $this->foreman, ['coordinates_with' => $this->p2->public_id])->assertJsonValidationErrors(['coordinates_with' => 'not on the chart']);

    // The other one moves to another site: the line stays, to his post, which is vacant now.
    // His post is removed from the chart: the line is forgotten.
    $this->hands[1]->update(['current_project_id' => $this->p2->id]);
    expect($line('4'))->toBe($box('5'))
        ->and(collect(($this->chart)()->json('data.members'))->firstWhere('id', $box('5'))['person'])->toBeNull();
    $this->hands[1]->update(['current_project_id' => $this->p1->id]);
    expect($line('4'))->toBe($box('5'));
    $this->deleteJson('/api/v1/org-chart/members/'.$box('5'))->assertNoContent();
    ($this->put)([$this->hands[1]], $this->foreman)->assertNoContent();
    expect($line('4'))->toBeNull();
});

it('puts a section in the row above or below the towers, and counts vacant posts apart', function () {
    $this->actingAs($this->editor);
    ($this->put)([$this->pm])->assertNoContent();
    $body = fn (array $over = []): array => ['project' => $this->p1->public_id, 'name' => 'Engineering', 'colour' => 'purple', ...$over];

    $this->postJson('/api/v1/org-chart/sections', $body(['name' => 'Safety']))->assertCreated()->assertJsonPath('data.row', 'above');
    $id = $this->postJson('/api/v1/org-chart/sections', $body(['row' => 'below']))->assertCreated()->assertJsonPath('data.row', 'below')->json('data.id');
    $this->putJson("/api/v1/org-chart/sections/{$id}", $body(['row' => 'beside']))->assertJsonValidationErrors('row');
    expect(($this->chart)()->json('data.sections.*.row'))->toBe(['above', 'below']);

    ($this->put)([$this->engineer], $this->pm, ['section' => $id])->assertNoContent();
    $this->postJson('/api/v1/org-chart/posts', [
        'project' => $this->p1->public_id, 'title' => 'BIM Manager', 'reports_to' => chartBox($this->p1, '1'), 'tower' => null, 'section' => $id, 'shift' => 'day',
    ])->assertCreated();
    expect($this->getJson('/api/v1/org-chart/setup?project='.$this->p1->public_id)->json('data.sections.1.people'))->toBe(1);
    $this->deleteJson("/api/v1/org-chart/sections/{$id}")->assertStatus(422)->assertJsonPath('message', 'Engineering still has 1 person and 1 vacant post. Move them on the chart first.');
});
