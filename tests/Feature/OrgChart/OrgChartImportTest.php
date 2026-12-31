<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Imports\Ppe\PpeWorkbook;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\OrgChartSection;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P901']);
    $engineer = Position::query()->create(['title' => 'Site Engineer']);
    foreach (range(1, 6) as $no) {
        Employee::factory()->onProject($this->project)->create(['employee_no' => (string) $no, 'position_id' => $engineer->id, 'contract_type' => ContractType::Staff]);
    }
    ProjectTower::query()->create(['project_id' => $this->project->id, 'name' => 'Tower 1']);
    OrgChartSection::query()->create(['project_id' => $this->project->id, 'name' => 'Civil', 'colour' => 'blue']);
    $this->actingAs(userWith([...ORG_CHART], $this->project));

    $this->upload = function (array $rows, bool $save, array $head = ['Employee No', 'Reports to', 'Tower', 'Department', 'Shift']): TestResponse {
        $path = tempnam(sys_get_temp_dir(), 'oc').'.xlsx';
        file_put_contents($path, Excel::raw(new class([$head, ...$rows]) implements FromArray
        {
            /** @param list<list<mixed>> $rows */
            public function __construct(private readonly array $rows) {}

            public function array(): array
            {
                return $this->rows;
            }
        }, Maatwebsite\Excel\Excel::XLSX));

        return $this->postJson('/api/v1/org-chart/import', [
            'project' => $this->project->public_id, 'file' => new UploadedFile($path, 'chart.xlsx', null, null, true), 'save' => $save,
        ]);
    };
    $this->lines = fn (): array => OrgChartMember::query()->with(['employee', 'manager.employee'])->get()
        ->mapWithKeys(fn (OrgChartMember $m): array => ['n'.$m->employee->employee_no => $m->manager?->employee->employee_no])->sortKeys()->all();
});

it('checks the file first, then saves the same result', function () {
    // The manager may stand below their people in the file.
    $rows = [[3, 2, 'tower 1', 'civil', 'Night'], [2, 1, '', '', ''], [1, 'top', '', '', ''], [4, '', '', '', '']];

    ($this->upload)($rows, false)->assertOk()->assertJson(['data' => ['new' => 3, 'changed' => 0, 'empty' => 1, 'problem_count' => 0]]);
    expect(OrgChartMember::query()->count())->toBe(0);

    ($this->upload)($rows, true)->assertOk()->assertJsonPath('data.new', 3);
    expect(($this->lines)())->toBe(['n1' => null, 'n2' => '1', 'n3' => '2']);
    $third = OrgChartMember::query()->whereRelation('employee', 'employee_no', '3')->sole();
    expect($third->tower?->name)->toBe('Tower 1')->and($third->section?->name)->toBe('Civil')->and($third->shift->value)->toBe('night');

    ($this->upload)($rows, true)->assertJson(['data' => ['new' => 0, 'changed' => 0, 'same' => 3]]);
    // Without the other columns only the manager changes.
    ($this->upload)([[3, 1]], true, ['Tally No.', 'Manager'])->assertJson(['data' => ['changed' => 1]]);
    expect($third->refresh()->tower_id)->not->toBeNull()->and(($this->lines)()['n3'])->toBe('1');
    // A file from before the column was renamed: Section is read as Department.
    ($this->upload)([[2, 1, '', 'Civil', '']], true, ['Employee No', 'Reports to', 'Tower', 'Section', 'Shift'])->assertJson(['data' => ['changed' => 1]]);
    expect(OrgChartMember::query()->whereRelation('employee', 'employee_no', '2')->sole()->section?->name)->toBe('Civil');
    ($this->upload)([[2, 1, '', 'Roads', '']], false)->assertJsonPath('data.problems.0.message', 'This project has no department called "Roads". Add it on Project setup first.');
});

it('reads the package: of the tower when there is one, of the file when there is none', function () {
    [$north, $south] = array_map(fn (string $name): ProjectPackage => ProjectPackage::query()->create(['project_id' => $this->project->id, 'name' => $name]), ['North', 'South']);
    ProjectTower::query()->where('name', 'Tower 1')->sole()->update(['package_id' => $north->id]);
    ProjectTower::query()->create(['project_id' => $this->project->id, 'name' => 'Tower 2']);
    $head = ['Employee No', 'Reports to', 'Package', 'Tower', 'Department', 'Shift'];
    $package = fn (string $no): ?string => OrgChartMember::query()->whereRelation('employee', 'employee_no', $no)->sole()->package?->name;

    ($this->upload)([[1, 'TOP', '', '', '', ''], [2, 1, '', 'Tower 1', '', ''], [3, 1, 'south', '', '', ''], [4, 1, 'North', 'Tower 1', '', '']], true, $head)
        ->assertOk()->assertJson(['data' => ['new' => 4, 'problem_count' => 0]]);
    expect([$package('1'), $package('2'), $package('3'), $package('4')])->toBe([null, 'North', 'South', 'North']);

    $problems = ($this->upload)([[5, 1, 'South', 'Tower 1', '', ''], [6, 1, 'North', 'Tower 2', '', ''], [2, 1, 'West', '', '', '']], false, $head)->json('data.problems.*.message');
    expect($problems)->toBe([
        'Tower 1 is part of the package North, not South.',
        'Tower 2 is in no package, so the package cannot be North. Leave Package empty, or put the tower in the package on Project setup.',
        'This project has no package called "West". Add it on Project setup first.',
    ]);

    // A file without the column changes no package; the list that is downloaded has it.
    ($this->upload)([[3, 1, '', '', '']], true)->assertJson(['data' => ['same' => 1]]);
    expect($package('3'))->toBe('South');
    $file = $this->get('/api/v1/org-chart/list.xlsx?project='.$this->project->public_id)->assertOk()->baseResponse->getFile()->getPathname();
    $rows = collect((new PpeWorkbook($file))->rows('Organisation chart'))->keyBy(fn (array $r): string => $r[0]);
    expect($rows['Employee no'][4])->toBe('Package')->and($rows['3'][4])->toBe('South')->and($rows['2'][4])->toBe('North');
});

it('lists the rows it cannot use and saves the others', function () {
    $other = Project::factory()->create(['company_id' => pivotCompany()->id]);
    Employee::factory()->onProject($other)->create(['employee_no' => '70', 'contract_type' => ContractType::Staff]);
    Employee::factory()->onProject($this->project)->create(['employee_no' => '71', 'contract_type' => ContractType::Labour]);

    $result = ($this->upload)([
        [1, 'TOP'],          // row 2
        ['', 1],             // 3: no number
        [999, 1],            // 4: unknown
        [70, 1],             // 5: other project
        [71, 1],             // 6: labour
        [1, 'TOP'],          // 7: twice
        [2, 1, 'Tower 9'],   // 8
        [3, 1, '', '', 'x'], // 9
        [4, 4],              // 10
        [5, 2],              // 11: hangs on row 8
        [6, 1],              // 12
    ], true)->assertOk();

    expect($result->json('data.problems.*.row'))->toBe([3, 4, 5, 6, 7, 8, 9, 10, 11])
        ->and($result->json('data.new'))->toBe(2)
        ->and(($this->lines)())->toBe(['n1' => null, 'n6' => '1']);
});

it('finds circles, also with people who are already on the chart', function () {
    $circle = ($this->upload)([[1, 'TOP'], [2, 3], [3, 4], [4, 2], [5, 4]], true)->assertOk();
    expect($circle->json('data.problems.*.row'))->toBe([3, 4, 5, 6])
        ->and($circle->json('data.problems.0.message'))->toContain('circle')
        ->and(($this->lines)())->toBe(['n1' => null]);

    ($this->upload)([[2, 1], [3, 2]], true)->assertJsonPath('data.new', 2);
    ($this->upload)([[2, 3]], true)->assertJsonPath('data.problem_count', 1);
    // Turned round in one file is fine.
    ($this->upload)([[3, 1], [2, 3]], true)->assertJsonPath('data.changed', 2);
    expect(($this->lines)())->toBe(['n1' => null, 'n2' => '3', 'n3' => '1']);
});

it('says what is wrong with the file', function () {
    ($this->upload)([[1, 2]], false, ['A', 'B'])->assertStatus(422)->assertJsonPath('message', 'The first sheet has no column called Employee no, Reports to. Download the list of people and use its headings.');
});

it('downloads the people as a list the upload reads back', function () {
    ($this->upload)([[1, 'TOP'], [2, 1, 'Tower 1', 'Civil', 'Night']], true)->assertOk();

    $file = $this->get('/api/v1/org-chart/list.xlsx?project='.$this->project->public_id)->assertOk()->baseResponse->getFile()->getPathname();
    $rows = array_values((new PpeWorkbook($file))->rows('Organisation chart'));
    expect($rows)->toHaveCount(7)
        ->and(array_slice($rows[2], 3))->toBe(['1', '', 'Tower 1', 'Civil', 'Night'])
        ->and(array_slice($rows[3], 3))->toBe(['', '', '', '', '']);

    $this->postJson('/api/v1/org-chart/import', [
        'project' => $this->project->public_id, 'file' => new UploadedFile($file, 'chart.xlsx', null, null, true), 'save' => true,
    ])->assertOk()->assertJson(['data' => ['same' => 2, 'empty' => 4, 'problem_count' => 0]]);
});

it('leaves vacant posts and the people under them as they are', function () {
    ($this->upload)([[1, 'TOP'], [2, 1]], true)->assertOk();
    $top = OrgChartMember::query()->whereRelation('employee', 'employee_no', '1')->sole();
    $post = OrgChartMember::query()->create(['project_id' => $this->project->id, 'post_title' => 'Site Engineer', 'reports_to_id' => $top->id]);
    OrgChartMember::query()->whereRelation('employee', 'employee_no', '2')->sole()->update(['reports_to_id' => $post->id]);

    // The list has no row for the post, and no manager for the person under it.
    $file = $this->get('/api/v1/org-chart/list.xlsx?project='.$this->project->public_id)->assertOk()->baseResponse->getFile()->getPathname();
    $rows = array_values((new PpeWorkbook($file))->rows('Organisation chart'));
    expect($rows)->toHaveCount(7)->and(array_slice($rows[2], 0, 4))->toBe(['2', $rows[2][1], 'Site Engineer', '']);

    $this->postJson('/api/v1/org-chart/import', [
        'project' => $this->project->public_id, 'file' => new UploadedFile($file, 'chart.xlsx', null, null, true), 'save' => true,
    ])->assertOk()->assertJson(['data' => ['same' => 1, 'empty' => 5, 'problem_count' => 0]]);
    // Somebody new under a person below the post: the line still ends at the top.
    ($this->upload)([[3, 2]], true)->assertJson(['data' => ['new' => 1, 'problem_count' => 0]]);
    expect(OrgChartMember::query()->whereRelation('employee', 'employee_no', '2')->sole()->reports_to_id)->toBe($post->id);
});
