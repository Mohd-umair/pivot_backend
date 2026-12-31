<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

const STRUCTURE = ['org-chart.towers.view', 'org-chart.designations.view', 'org-chart.designations.edit'];
const REQUIREMENT = ['employees.list.view', 'org-chart.chart.view', 'org-chart.chart.edit', 'org-chart.requirement.view', 'org-chart.requirement.edit'];

beforeEach(function () {
    [$this->p1, $this->p2] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P901', 'P902'],
    );
    $this->position = fn (string $title, ?string $under = null): Position => Position::query()->updateOrCreate(
        ['title' => $title],
        $under === null ? [] : ['works_under_id' => Position::query()->where('title', $under)->value('id'), 'works_under_source' => 'manual'],
    );
    $this->person = fn (string $title, ContractType $contract = ContractType::Staff, ?Project $project = null): Employee => Employee::factory()
        ->onProject($project ?? $this->p1)->create(['position_id' => ($this->position)($title)->id, 'contract_type' => $contract]);
    $this->designations = fn (): array => collect($this->getJson('/api/v1/org-chart/designations')->assertOk()->json('data'))
        ->mapWithKeys(fn (array $d): array => [$d['title'] => [$d['works_under']['title'] ?? null, $d['works_under_source']]])->all();
    $this->rows = fn (?Project $p = null, ?string $package = null): array => collect(
        $this->getJson('/api/v1/org-chart/requirement?project='.($p ?? $this->p1)->public_id.($package === null ? '' : '&package='.$package))->assertOk()->json('data.rows'),
    )->keyBy('title')->all();
    $this->save = fn (array $needs, ?Project $p = null, ?string $package = null) => $this->putJson('/api/v1/org-chart/requirement', [
        'project' => ($p ?? $this->p1)->public_id,
        ...($package === null ? [] : ['package' => $package]),
        'needs' => collect($needs)->map(fn (int $count, string $title): array => ['position' => ($this->position)($title)->public_id, 'count' => $count])->values()->all(),
    ]);
    /** title of a designation => how many of its posts stand under each post above, e.g. ['Site Engineer' => [4, 4, 4]] */
    $this->spread = function (string $title, ?Project $p = null): array {
        $members = collect($this->getJson('/api/v1/org-chart?project='.($p ?? $this->p1)->public_id)->assertOk()->json('data.members'))->keyBy('id');

        return $members->where('position.title', $title)
            ->groupBy(fn (array $m): string => $m['reports_to'] === null ? 'TOP' : $members[$m['reports_to']]['position']['title'].' '.$m['reports_to'])
            ->mapToGroups(fn ($group, string $key): array => [explode(' 0', $key)[0] === 'TOP' ? 'TOP' : $members[substr($key, -26)]['position']['title'] => $group->count()])
            ->map->sort()->map->values()->map->all()->all();
    };
});

it('keeps one standard structure, set by an admin of all projects', function () {
    foreach (['Project Manager', 'Site Engineer', 'Foreman'] as $title) {
        ($this->position)($title);
    }
    $url = fn (string $title): string => '/api/v1/org-chart/designations/'.($this->position)($title)->public_id;
    $under = fn (?string $title): array => ['works_under' => $title === null ? null : ($this->position)($title)->public_id];

    $this->actingAs(userWith(STRUCTURE, $this->p1))->putJson($url('Foreman'), $under('Site Engineer'))->assertForbidden(); // company-wide only
    $this->actingAs(userWith(STRUCTURE));
    $this->putJson($url('Foreman'), $under('Site Engineer'))->assertOk()->assertJsonPath('data.works_under.title', 'Site Engineer');
    $this->putJson($url('Site Engineer'), $under('Project Manager'))->assertOk();
    expect(($this->designations)())->toMatchArray([
        'Project Manager' => [null, null], 'Site Engineer' => ['Project Manager', 'manual'], 'Foreman' => ['Site Engineer', 'manual'],
    ]);

    // Never a circle.
    $this->putJson($url('Foreman'), $under('Foreman'))->assertJsonValidationErrors(['works_under' => 'cannot work under itself']);
    $this->putJson($url('Project Manager'), $under('Foreman'))->assertJsonValidationErrors(['works_under' => 'Foreman is below Project Manager']);
    $this->putJson($url('Foreman'), ['works_under' => (string) Str::ulid()])->assertJsonValidationErrors('works_under');

    // The top of the structure is a choice too; the other setting of the row is left alone.
    $this->putJson($url('Site Engineer'), ['show_on_chart' => false])->assertOk();
    $this->putJson($url('Project Manager'), $under(null))->assertOk();
    expect(($this->designations)())->toMatchArray(['Project Manager' => [null, 'manual'], 'Site Engineer' => ['Project Manager', 'manual']]);
});

it('fills in a draft of the structure from the titles, and leaves what an admin chose', function () {
    foreach ([
        'Project Director', 'Project Manager', 'Sr. Site Engineer', 'Site Engineer', 'Foreman - Civil', 'Foreman - Mason',
        'CHARGE HAND (MASON)', 'Charge Hand (Painter)', 'QA/QC Engineer', 'QC Inspector - DAY', 'Sr. Quantity Surveyor',
        'Quantity Surveyor', 'Asst. Quantity Surveyor', 'Land Surveyor', 'Time Keeper', 'Office Boy',
    ] as $title) {
        ($this->position)($title);
    }
    ($this->position)('Store Keeper', 'Project Manager'); // chosen by hand before
    ($this->person)('Foreman - Civil');
    ($this->person)('Foreman - Civil');
    ($this->person)('Foreman - Mason');

    $this->actingAs(userWith(STRUCTURE, $this->p1))->postJson('/api/v1/org-chart/designations/draft')->assertForbidden();
    $this->actingAs(userWith(STRUCTURE));
    $this->postJson('/api/v1/org-chart/designations/draft')->assertOk()->assertJsonPath('data.filled', 14);

    expect(($this->designations)())->toMatchArray([
        'Project Director' => [null, null],
        'Project Manager' => ['Project Director', 'draft'],
        // Sr. X stands above X; the designations the company does not have are skipped.
        'Sr. Site Engineer' => ['Project Manager', 'draft'],
        'Site Engineer' => ['Sr. Site Engineer', 'draft'],
        'Foreman - Civil' => ['Site Engineer', 'draft'],
        // The same trade first, else the designation most people have.
        'CHARGE HAND (MASON)' => ['Foreman - Mason', 'draft'],
        'Charge Hand (Painter)' => ['Foreman - Civil', 'draft'],
        'QA/QC Engineer' => ['Project Director', 'draft'],
        'QC Inspector - DAY' => ['QA/QC Engineer', 'draft'],
        'Sr. Quantity Surveyor' => ['Project Director', 'draft'],
        'Quantity Surveyor' => ['Sr. Quantity Surveyor', 'draft'],
        'Asst. Quantity Surveyor' => ['Quantity Surveyor', 'draft'],
        'Land Surveyor' => ['Project Manager', 'draft'], // under the project engineer, which the company does not have; a quantity surveyor is no surveyor
        'Time Keeper' => ['Project Director', 'draft'],
        'Office Boy' => [null, null], // not on the sample chart
        'Store Keeper' => ['Project Manager', 'manual'],
    ]);

    // A second click changes nothing; a draft that is confirmed or cleared stays as the admin left it.
    $url = fn (string $title): string => '/api/v1/org-chart/designations/'.($this->position)($title)->public_id;
    $this->putJson($url('Foreman - Civil'), ['works_under' => ($this->position)('Site Engineer')->public_id])->assertOk();
    $this->putJson($url('Time Keeper'), ['works_under' => null])->assertOk();
    $this->postJson('/api/v1/org-chart/designations/draft')->assertOk()->assertJsonPath('data.filled', 0);
    expect(($this->designations)())->toMatchArray(['Foreman - Civil' => ['Site Engineer', 'manual'], 'Time Keeper' => [null, 'manual']]);
});

it('makes the chart of a project from the numbers', function () {
    ($this->position)('Project Manager');
    ($this->position)('Construction Manager', 'Project Manager');
    ($this->position)('Site Engineer', 'Construction Manager');
    ($this->position)('Foreman', 'Site Engineer');
    ($this->position)('Charge Hand (Mason)', 'Foreman');
    ($this->position)('Store Keeper');
    ($this->person)('Site Engineer', project: $this->p2);
    ($this->person)('Site Engineer', project: $this->p2);
    ($this->person)('Charge Hand (Mason)', ContractType::Labour);
    ($this->person)('Mason', ContractType::Labour);

    $this->actingAs(userWith(REQUIREMENT, $this->p1));
    $rows = ($this->rows)();
    // Staff, foremen and charge hands that somebody has, in the order of the structure. No labour.
    expect(array_keys($rows))->toBe(['Site Engineer', 'Charge Hand (Mason)'])
        ->and($rows['Site Engineer'])->toMatchArray(['level' => 2, 'under' => 'Construction Manager', 'in_structure' => true, 'people' => 2, 'free' => 2, 'posts' => 0, 'filled' => 0, 'vacant' => 0]);

    // No construction manager on this project: the engineers stand under the project manager.
    ($this->save)(['Project Manager' => 1, 'Site Engineer' => 3, 'Foreman' => 12, 'Charge Hand (Mason)' => 5, 'Store Keeper' => 2])
        ->assertOk()->assertJsonPath('data', ['added' => 23, 'removed' => 0]);
    expect(($this->spread)('Project Manager'))->toBe(['TOP' => [1]])
        ->and(($this->spread)('Site Engineer'))->toBe(['Project Manager' => [3]])
        ->and(($this->spread)('Foreman'))->toBe(['Site Engineer' => [4, 4, 4]])
        ->and(collect(($this->spread)('Charge Hand (Mason)')['Foreman'])->sum())->toBe(5)
        ->and(max(($this->spread)('Charge Hand (Mason)')['Foreman']))->toBe(1)
        ->and(($this->spread)('Store Keeper'))->toBe(['TOP' => [2]]); // not in the structure: the top of the chart

    $rows = ($this->rows)();
    expect(array_keys($rows))->toBe(['Project Manager', 'Site Engineer', 'Foreman', 'Charge Hand (Mason)', 'Store Keeper'])
        ->and($rows['Foreman'])->toMatchArray(['posts' => 12, 'filled' => 0, 'vacant' => 12, 'people' => 0])
        ->and($rows['Store Keeper'])->toMatchArray(['in_structure' => false, 'under' => null, 'level' => 0]);

    // More later: what is there stays, the new posts go where the fewest are.
    ($this->save)(['Site Engineer' => 4, 'Foreman' => 14])->assertOk()->assertJsonPath('data.added', 3);
    expect(($this->spread)('Foreman'))->toBe(['Site Engineer' => [2, 4, 4, 4]]);
});

it('takes vacant posts away for a lower number, and never a post with a person', function () {
    ($this->position)('Project Manager');
    ($this->position)('Site Engineer', 'Project Manager');
    ($this->position)('Foreman', 'Site Engineer');
    $engineers = [($this->person)('Site Engineer'), ($this->person)('Site Engineer')];
    ($this->person)('Site Engineer', project: $this->p2);

    $this->actingAs(userWith(REQUIREMENT, $this->p1));
    ($this->save)(['Project Manager' => 1, 'Site Engineer' => 2, 'Foreman' => 4])->assertOk();
    $posts = OrgChartMember::query()->with('manager')->where('position_id', ($this->position)('Site Engineer')->id)->orderBy('id')->get();
    foreach ($engineers as $i => $engineer) {
        $this->postJson('/api/v1/org-chart/members', [
            'project' => $this->p1->public_id, 'people' => [$engineer->public_id], 'post' => $posts[$i]->public_id,
            'reports_to' => $posts[$i]->manager?->public_id, 'tower' => null, 'section' => null, 'shift' => 'day',
        ])->assertNoContent();
    }
    expect(($this->rows)()['Site Engineer'])->toMatchArray(['people' => 3, 'free' => 1, 'posts' => 2, 'filled' => 2, 'vacant' => 0]);

    // Both posts have a person: nothing is taken away, and nothing else of the save happens either.
    ($this->save)(['Site Engineer' => 1, 'Foreman' => 6])->assertJsonValidationErrors(['needs' => 'Site Engineer: 2 of its posts have a person in them. Type 2 or more']);
    expect(($this->rows)()['Foreman']['posts'])->toBe(4);

    // One engineer is taken out of the post: now it can go, and its foremen move to the other engineer.
    $this->deleteJson("/api/v1/org-chart/members/{$posts[0]->public_id}/person")->assertNoContent();
    ($this->save)(['Site Engineer' => 1])->assertOk()->assertJsonPath('data', ['added' => 0, 'removed' => 1]);
    expect(($this->spread)('Foreman'))->toBe(['Site Engineer' => [4]])
        ->and(($this->rows)()['Site Engineer'])->toMatchArray(['posts' => 1, 'filled' => 1, 'free' => 2]);

    // No other post of that designation is left: the foremen move up to the project manager.
    $this->deleteJson("/api/v1/org-chart/members/{$posts[1]->public_id}/person")->assertNoContent();
    ($this->save)(['Site Engineer' => 0, 'Foreman' => 3])->assertOk()->assertJsonPath('data', ['added' => 0, 'removed' => 2]);
    expect(($this->spread)('Foreman'))->toBe(['Project Manager' => [3]]);

    // 0 takes them all.
    ($this->save)(['Foreman' => 0])->assertOk()->assertJsonPath('data.removed', 3);
    expect(($this->rows)())->not->toHaveKey('Foreman');
});

it('keeps the numbers per package when the project is divided into packages', function () {
    ($this->position)('Project Director');
    ($this->position)('Project Manager', 'Project Director');
    ($this->position)('Site Engineer', 'Project Manager');
    ($this->position)('Foreman', 'Site Engineer');
    [$t1, $t2] = array_map(fn (string $name): ProjectPackage => ProjectPackage::query()->create(['project_id' => $this->p1->id, 'name' => $name]), ['T1', 'T2']);
    $elsewhere = ProjectPackage::query()->create(['project_id' => $this->p2->id, 'name' => 'T9']);

    $this->actingAs(userWith(REQUIREMENT, $this->p1));
    $this->getJson('/api/v1/org-chart/requirement?project='.$this->p1->public_id)->assertOk()
        ->assertJsonPath('data.packages', [['id' => $t1->public_id, 'name' => 'T1', 'posts' => 0], ['id' => $t2->public_id, 'name' => 'T2', 'posts' => 0]])
        ->assertJsonPath('data.outside', 0);

    // The whole project is the sum of its packages: a number is typed for a package, or for no package.
    ($this->save)(['Project Director' => 1])->assertJsonValidationErrors(['package' => 'Choose a package first']);
    ($this->save)(['Project Director' => 1], package: $elsewhere->public_id)->assertJsonValidationErrors(['package' => 'Choose a package of this project.']);
    ($this->save)(['Project Director' => 1], package: 'none')->assertOk()->assertJsonPath('data.added', 1);
    ($this->save)(['Project Manager' => 1, 'Site Engineer' => 2, 'Foreman' => 4], package: $t1->public_id)->assertOk()->assertJsonPath('data.added', 7);
    ($this->save)(['Project Manager' => 1, 'Foreman' => 3], package: $t2->public_id)->assertOk()->assertJsonPath('data.added', 4);

    // A post stands under a post of its own package; a package without one, under the posts of the whole project.
    expect(($this->spread)('Project Manager'))->toBe(['Project Director' => [2]])
        ->and(($this->spread)('Site Engineer'))->toBe(['Project Manager' => [2]])
        ->and(($this->spread)('Foreman'))->toBe(['Site Engineer' => [2, 2], 'Project Manager' => [3]])
        ->and(OrgChartMember::query()->where('package_id', $t2->id)->count())->toBe(4)
        ->and(OrgChartMember::query()->whereNull('package_id')->count())->toBe(1);

    // Every package has the same list; the numbers are its own, and the whole project adds them up.
    expect(($this->rows)(package: $t1->public_id)['Foreman'])->toMatchArray(['posts' => 4, 'vacant' => 4])
        ->and(($this->rows)(package: $t2->public_id)['Foreman']['posts'])->toBe(3)
        ->and(($this->rows)(package: $t2->public_id)['Site Engineer']['posts'])->toBe(0)
        ->and(($this->rows)(package: 'none')['Project Director']['posts'])->toBe(1)
        ->and(($this->rows)(package: 'none')['Foreman']['posts'])->toBe(0)
        ->and(($this->rows)()['Foreman']['posts'])->toBe(7)
        ->and(($this->rows)()['Project Manager']['posts'])->toBe(2);
    $this->getJson('/api/v1/org-chart/requirement?project='.$this->p1->public_id)->assertOk()
        ->assertJsonPath('data.packages.0.posts', 7)->assertJsonPath('data.packages.1.posts', 4)->assertJsonPath('data.outside', 1);
    $this->getJson('/api/v1/org-chart/requirement?project='.$this->p1->public_id.'&package='.$elsewhere->public_id)->assertJsonValidationErrors('package');

    // A lower number takes the vacant posts of that package only.
    ($this->save)(['Foreman' => 1], package: $t2->public_id)->assertOk()->assertJsonPath('data', ['added' => 0, 'removed' => 2]);
    expect(($this->rows)(package: $t1->public_id)['Foreman']['posts'])->toBe(4)
        ->and(($this->rows)()['Foreman']['posts'])->toBe(5);

    // More engineers for T2 later: they stand under the project manager of T2, not under the one of T1.
    ($this->save)(['Site Engineer' => 2], package: $t2->public_id)->assertOk();
    $engineers = OrgChartMember::query()->with('manager')->where('package_id', $t2->id)->where('position_id', ($this->position)('Site Engineer')->id)->get();
    expect($engineers)->toHaveCount(2)
        ->and($engineers->map(fn (OrgChartMember $m): ?int => $m->manager?->package_id)->unique()->all())->toBe([$t2->id]);
});

it('asks for the permission on that project', function () {
    ($this->position)('Project Manager');
    ($this->person)('Project Manager');

    $this->actingAs(userWith(['employees.list.view', 'org-chart.chart.view', 'org-chart.requirement.view'], $this->p1));
    $this->getJson('/api/v1/org-chart/requirement?project='.$this->p1->public_id)->assertOk()->assertJsonPath('data.can_edit', false);
    $this->getJson('/api/v1/org-chart/requirement?project='.$this->p2->public_id)->assertForbidden();
    ($this->save)(['Project Manager' => 1])->assertForbidden();

    $this->actingAs(userWith(REQUIREMENT, $this->p1));
    $this->getJson('/api/v1/org-chart/requirement?project='.$this->p1->public_id)->assertOk()->assertJsonPath('data.can_edit', true);
    ($this->save)(['Project Manager' => 1], $this->p2)->assertForbidden();
    ($this->save)(['Project Manager' => 201])->assertJsonValidationErrors(['needs.0.count' => 'Type 200 or less']);
    ($this->save)(['Project Manager' => -1])->assertJsonValidationErrors('needs.0.count');
    $this->putJson('/api/v1/org-chart/requirement', ['project' => $this->p1->public_id, 'needs' => [['position' => (string) Str::ulid(), 'count' => 1]]])
        ->assertJsonValidationErrors('needs');
    $this->actingAs(userWith(ORG_CHART, $this->p1))->getJson('/api/v1/org-chart/requirement?project='.$this->p1->public_id)->assertForbidden();
});

it('offers the people of the whole company for a vacant post, with their project and their post now', function () {
    ($this->position)('Site Engineer');
    ($this->position)('Foreman', 'Site Engineer');
    $waiting = ($this->person)('Foreman'); // of this project, in no post
    $free = ($this->person)('Foreman', project: $this->p2); // of another project, in no post
    $placed = ($this->person)('Foreman', project: $this->p2); // holds a post on the chart of P902
    $left = ($this->person)('Foreman', project: $this->p2);
    $left->update(['status' => EmployeeStatus::Left]);
    $engineer = ($this->person)('Site Engineer', project: $this->p2);
    ($this->person)('Mason', ContractType::Labour, $this->p2);

    $all = [...REQUIREMENT, 'org-chart.candidates.view'];
    $this->actingAs(userWith($all, $this->p2));
    $place = fn (Project $project, Employee $person, ?string $post = null) => $this->postJson('/api/v1/org-chart/members', [
        'project' => $project->public_id, 'people' => [$person->public_id], 'post' => $post,
        'reports_to' => null, 'tower' => null, 'section' => null, 'shift' => 'day',
    ]);
    $place($this->p2, $placed)->assertNoContent();

    // P901 gets two foreman posts from the numbers.
    $this->actingAs(userWith($all, $this->p1));
    ($this->save)(['Foreman' => 2])->assertOk();
    [$post, $second] = OrgChartMember::query()->where('project_id', $this->p1->id)->orderBy('id')->pluck('public_id')->all();
    $list = fn (array $more = []) => $this->getJson('/api/v1/org-chart/candidates?'.http_build_query(['project' => $this->p1->public_id, 'post' => $post, ...$more]))->assertOk();

    // This project first, then those in no post, then those who hold one. Nobody who left, no other designation.
    $found = $list()->json('data');
    expect($found['total'])->toBe(3)
        ->and(array_map(fn (array $p): array => [$p['id'], $p['group'], $p['project']['code'], $p['holds']], $found['people']))->toBe([
            [$waiting->public_id, 'here', 'P901', []],
            [$free->public_id, 'free', 'P902', []],
            [$placed->public_id, 'placed', 'P902', [['project' => 'P902', 'post' => 'Foreman', 'package' => null]]],
        ])
        ->and($list(['search' => $free->employee_no])->json('data.people.*.id'))->toBe([$free->public_id])
        ->and($list(['others' => 1])->json('data.people.*.id'))->toContain($engineer->public_id)
        ->and($list(['others' => 1])->json('data.total'))->toBe(4);

    // Somebody of another project goes into the post: the chart shows them, their project stays.
    $place($this->p1, $placed, $post)->assertNoContent();
    $box = collect($this->getJson('/api/v1/org-chart?project='.$this->p1->public_id)->json('data.members'))->firstWhere('id', $post);
    expect($box['person']['id'])->toBe($placed->public_id)
        ->and($box['is_shared'])->toBeTrue()
        ->and($placed->refresh()->current_project_id)->toBe($this->p2->id)
        // Now they hold two posts, and are not offered for the other post of this chart.
        ->and($this->getJson('/api/v1/org-chart/candidates?project='.$this->p1->public_id.'&post='.$second)->json('data.people.*.id'))
        ->toBe([$waiting->public_id, $free->public_id]);

    // A post that is filled has no candidates.
    $this->getJson('/api/v1/org-chart/candidates?project='.$this->p1->public_id.'&post='.$post)->assertJsonValidationErrors('post');
});

it('keeps the people of other projects from somebody without that permission', function () {
    ($this->position)('Foreman');
    $other = ($this->person)('Foreman', project: $this->p2);
    $this->actingAs(userWith(REQUIREMENT, $this->p1));
    ($this->save)(['Foreman' => 1])->assertOk();
    $post = OrgChartMember::query()->where('project_id', $this->p1->id)->value('public_id');
    $url = '/api/v1/org-chart/candidates?project='.$this->p1->public_id.'&post='.$post;
    $place = fn () => $this->postJson('/api/v1/org-chart/members', [
        'project' => $this->p1->public_id, 'people' => [$other->public_id], 'post' => $post,
        'reports_to' => null, 'tower' => null, 'section' => null, 'shift' => 'day',
    ]);

    Storage::fake('local');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    Storage::disk('local')->put('p.png', $png);
    $other->forceFill(['photo_file_id' => StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'disk' => 'local', 'path' => 'p.png', 'mime' => 'image/png', 'size_bytes' => strlen($png)])->id])->save();
    $photos = "/api/v1/org-chart/photos?project={$this->p1->public_id}&people[]={$other->public_id}";

    // Changing the chart alone does not show, or take, the people of a project the user cannot see.
    $this->getJson($url)->assertForbidden();
    $place()->assertJsonValidationErrors('people');
    expect($this->getJson($photos)->assertOk()->json('data'))->toBe([]);

    // The permission counts on the project of the chart, and needs the right to change that chart.
    $this->actingAs(userWith([...REQUIREMENT, 'org-chart.candidates.view'], $this->p2))->getJson($url)->assertForbidden();
    $this->actingAs(userWith(['employees.list.view', 'org-chart.chart.view', 'org-chart.candidates.view'], $this->p1))->getJson($url)->assertForbidden();

    $this->actingAs(userWith([...REQUIREMENT, 'org-chart.candidates.view'], $this->p1));
    $this->getJson($url)->assertOk()->assertJsonPath('data.people.0.id', $other->public_id);
    expect(array_keys($this->getJson($photos)->assertOk()->json('data')))->toBe([$other->public_id]);
    $place()->assertNoContent();
});
