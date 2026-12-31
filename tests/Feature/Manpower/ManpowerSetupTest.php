<?php

declare(strict_types=1);

use App\Contracts\Attendance\PunchSource;
use App\Models\AttendanceWorkDay;
use App\Models\Employee;
use App\Models\LabourSupplier;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use App\Models\ProjectZone;
use App\Models\SupplierWorker;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    [$this->p164, $this->p165] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P164', 'P165'],
    );
    $this->site = userWith([...MANPOWER_SETUP], $this->p164);
    $this->body = fn (array $over = []): array => [
        'project' => $this->p164->public_id, 'punch_no' => '285056', 'name' => 'Ravi Kumar', 'supplier' => 'Al Noor', 'trade' => 'Carpenter', ...$over,
    ];
});

/** A day of someone the app does not know. */
function strangerDay(string $punchNo, ?Project $project = null): AttendanceWorkDay
{
    // Straight into the table, as the sync does: the date keeps no time on SQLite.
    AttendanceWorkDay::query()->toBase()->insert([
        'public_id' => (string) Str::ulid(), 'company_id' => pivotCompany()->id, 'punch_no' => $punchNo, 'project_id' => $project?->id, 'work_date' => '2026-12-22',
        'shift' => 'day', 'in_at' => '2026-12-22 02:00:00', 'punches' => 1, 'is_incomplete' => true,
    ]);

    return AttendanceWorkDay::query()->where('punch_no', $punchNo)->sole();
}

/** @param list<list<mixed>> $rows */
function workerFile(array $rows): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sw').'.xlsx';
    file_put_contents($path, Excel::raw(new class($rows) implements FromArray
    {
        /** @param list<list<mixed>> $rows */
        public function __construct(private readonly array $rows) {}

        public function array(): array
        {
            return $this->rows;
        }
    }, Maatwebsite\Excel\Excel::XLSX));

    return new UploadedFile($path, 'workers.xlsx', null, null, true);
}

it('keeps zones per project, for those who may set up that project', function () {
    $this->actingAs($this->site);
    $id = $this->postJson('/api/v1/manpower/zones', ['project' => $this->p164->public_id, 'name' => '  Zone   A '])
        ->assertCreated()->assertJsonPath('data.name', 'Zone A')->assertJsonPath('data.project.code', 'P164')->json('data.id');

    $this->postJson('/api/v1/manpower/zones', ['project' => $this->p164->public_id, 'name' => 'zone a'])->assertJsonValidationErrors('name');
    $this->postJson('/api/v1/manpower/zones', ['project' => $this->p165->public_id, 'name' => 'Zone A'])->assertJsonValidationErrors('project');
    $this->putJson("/api/v1/manpower/zones/{$id}", ['name' => 'Zone A', 'is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);

    $other = ProjectZone::query()->create(['project_id' => $this->p165->id, 'name' => 'Podium']);
    $this->putJson("/api/v1/manpower/zones/{$other->public_id}", ['name' => 'X'])->assertForbidden();
    $this->deleteJson("/api/v1/manpower/zones/{$other->public_id}")->assertForbidden();
    expect($this->getJson('/api/v1/manpower/zones')->json('data.*.name'))->toBe(['Zone A']);

    $this->deleteJson("/api/v1/manpower/zones/{$id}")->assertNoContent();
    // The name of a deleted zone is free again.
    $this->postJson('/api/v1/manpower/zones', ['project' => $this->p164->public_id, 'name' => 'Zone A'])->assertCreated();

    $this->actingAs(userWith([...MANPOWER_VIEW]))->getJson('/api/v1/manpower/zones')->assertForbidden();
});

it('says which package and tower a work area is part of', function () {
    $package = ProjectPackage::query()->create(['project_id' => $this->p164->id, 'name' => 'Package T1']);
    $retail = ProjectPackage::query()->create(['project_id' => $this->p164->id, 'name' => 'Retail']);
    $tower = ProjectTower::query()->create(['project_id' => $this->p164->id, 'name' => 'Tower 1', 'package_id' => $package->id]);
    $elsewhere = ProjectPackage::query()->create(['project_id' => $this->p165->id, 'name' => 'Other']);

    $this->actingAs($this->site);
    $this->getJson('/api/v1/manpower/zones/places?project='.$this->p164->public_id)->assertOk()
        ->assertJsonPath('data.packages', [['id' => $package->public_id, 'name' => 'Package T1'], ['id' => $retail->public_id, 'name' => 'Retail']])
        ->assertJsonPath('data.towers', [['id' => $tower->public_id, 'name' => 'Tower 1', 'package' => $package->public_id]]);
    $this->getJson('/api/v1/manpower/zones/places?project='.$this->p165->public_id)->assertNotFound();

    // In a tower: the package is the tower's, whatever was sent.
    $id = $this->postJson('/api/v1/manpower/zones', ['project' => $this->p164->public_id, 'name' => 'Level 5', 'tower' => $tower->public_id, 'package' => $retail->public_id])
        ->assertCreated()->assertJsonPath('data.tower.name', 'Tower 1')->assertJsonPath('data.package.name', 'Package T1')->json('data.id');
    // Outside the towers: the package alone. Neither: an area of the whole project.
    $this->postJson('/api/v1/manpower/zones', ['project' => $this->p164->public_id, 'name' => 'Cooling plant', 'package' => $retail->public_id])
        ->assertCreated()->assertJsonPath('data.tower', null)->assertJsonPath('data.package.id', $retail->public_id);
    $this->postJson('/api/v1/manpower/zones', ['project' => $this->p164->public_id, 'name' => 'Site office'])
        ->assertCreated()->assertJsonPath('data.tower', null)->assertJsonPath('data.package', null);
    $this->postJson('/api/v1/manpower/zones', ['project' => $this->p164->public_id, 'name' => 'Yard', 'package' => $elsewhere->public_id])
        ->assertJsonValidationErrors(['package' => 'Choose a package of this project.']);

    // A change that says nothing about them leaves them; null takes the area out.
    $this->putJson("/api/v1/manpower/zones/{$id}", ['name' => 'Level 6'])->assertOk()->assertJsonPath('data.tower.name', 'Tower 1')->assertJsonPath('data.package.name', 'Package T1');
    expect(collect($this->getJson('/api/v1/manpower/zones')->assertOk()->json('data'))->mapWithKeys(fn (array $z): array => [$z['name'] => [$z['package']['name'] ?? null, $z['tower']['name'] ?? null]])->all())
        ->toBe(['Site office' => [null, null], 'Cooling plant' => ['Retail', null], 'Level 6' => ['Package T1', 'Tower 1']]);

    // The tower moves to another package: its work areas move with it. A deleted tower leaves them in the package.
    $this->actingAs(userWith(['org-chart.towers.view', 'org-chart.towers.edit', 'org-chart.towers.delete'], $this->p164));
    $this->putJson("/api/v1/org-chart/towers/{$tower->public_id}", ['name' => 'Tower 1', 'package' => $retail->public_id])->assertOk();
    expect(ProjectZone::query()->where('public_id', $id)->sole()->package_id)->toBe($retail->id);
    $this->deleteJson("/api/v1/org-chart/towers/{$tower->public_id}")->assertNoContent();
    expect(ProjectZone::query()->where('public_id', $id)->sole())->tower_id->toBeNull()->package_id->toBe($retail->id);

    $this->actingAs($this->site)->putJson("/api/v1/manpower/zones/{$id}", ['name' => 'Level 6', 'package' => null])->assertOk()->assertJsonPath('data.package', null);
});

it('gives the days of a punch number their supplier worker', function () {
    $day = strangerDay('285056');
    $this->actingAs($this->site);
    $id = $this->postJson('/api/v1/manpower/supplier-workers', ($this->body)())->assertCreated()
        ->assertJsonPath('data.supplier.name', 'Al Noor')->json('data.id');

    // Includes View daily attendance; the day had no project, so it gets the worker's.
    $row = $this->getJson('/api/v1/attendance/daily?date=2026-12-22&who=supplier')->assertOk();
    expect($row->json('data.0.supplier_worker'))->toBe(['name' => 'Ravi Kumar', 'supplier' => 'Al Noor', 'trade' => 'Carpenter'])
        ->and($row->json('data.0.project.code'))->toBe('P164')
        ->and($row->json('totals'))->toMatchArray(['supplier' => 1, 'unknown' => 0])
        ->and($this->getJson('/api/v1/attendance/daily?date=2026-12-22&search=ravi')->json('meta.total'))->toBe(1);

    // A corrected number lets the old days go.
    $this->putJson("/api/v1/manpower/supplier-workers/{$id}", ($this->body)(['punch_no' => '285057', 'is_active' => false]))
        ->assertOk()->assertJsonPath('data.is_active', false);
    expect($day->refresh()->supplier_worker_id)->toBeNull();

    $this->putJson("/api/v1/manpower/supplier-workers/{$id}", ($this->body)())->assertOk();
    $this->deleteJson("/api/v1/manpower/supplier-workers/{$id}")->assertNoContent();
    expect($day->refresh()->supplier_worker_id)->toBeNull();
    // The number is free again.
    $this->postJson('/api/v1/manpower/supplier-workers', ($this->body)())->assertCreated();
    expect(LabourSupplier::query()->count())->toBe(1);
});

it('refuses a number that is taken, an employee number and another project', function () {
    Employee::factory()->create(['company_id' => pivotCompany()->id, 'employee_no' => '10001', 'current_project_id' => $this->p165->id]);
    $this->actingAs($this->site);
    $this->postJson('/api/v1/manpower/supplier-workers', ($this->body)())->assertCreated();

    $this->postJson('/api/v1/manpower/supplier-workers', ($this->body)())->assertJsonValidationErrors('punch_no');
    $this->postJson('/api/v1/manpower/supplier-workers', ($this->body)(['punch_no' => '10001']))->assertJsonValidationErrors('punch_no');
    $this->postJson('/api/v1/manpower/supplier-workers', ($this->body)(['punch_no' => '28 50']))->assertJsonValidationErrors('punch_no');
    $this->postJson('/api/v1/manpower/supplier-workers', ($this->body)(['punch_no' => '9', 'project' => $this->p165->public_id]))->assertJsonValidationErrors('project');

    $admin = userWith([...MANPOWER_SETUP]);
    $other = $this->actingAs($admin)->postJson('/api/v1/manpower/supplier-workers', ($this->body)(['punch_no' => '9', 'project' => $this->p165->public_id]))->assertCreated()->json('data.id');
    $this->actingAs($this->site)->putJson("/api/v1/manpower/supplier-workers/{$other}", ($this->body)(['punch_no' => '9']))->assertForbidden();
    $this->deleteJson("/api/v1/manpower/supplier-workers/{$other}")->assertForbidden();
    expect($this->getJson('/api/v1/manpower/supplier-workers')->json('data.*.punch_no'))->toBe(['285056'])
        ->and($this->getJson('/api/v1/manpower/options')->json('data.projects.*.code'))->toBe(['P164'])
        ->and($this->actingAs($admin)->getJson('/api/v1/manpower/supplier-workers?search=ravi&status=active')->json('totals'))
        ->toBe(['active' => 2, 'left' => 0, 'suppliers' => 1]);
});

it('checks an Excel list first and saves only the good rows', function () {
    Employee::factory()->create(['company_id' => pivotCompany()->id, 'employee_no' => '10001', 'current_project_id' => $this->p165->id]);
    $this->actingAs(userWith([...MANPOWER_SETUP]))->postJson('/api/v1/manpower/supplier-workers', ($this->body)(['punch_no' => '700', 'project' => $this->p165->public_id]));
    $this->actingAs($this->site)->postJson('/api/v1/manpower/supplier-workers', ($this->body)());
    strangerDay('285060');
    $rows = [
        ['Al Noor workers, December'],
        ['Name', 'Punch No', 'Supplier', 'Trade'],
        ['Ravi Kumar', 285056, 'AL NOOR', null], // the same; an empty trade changes nothing
        ['Sunil', 285060, 'Al Noor', 'Mason'],
        ['Sunil again', 285060, 'Al Noor', 'Mason'],
        ['An employee', 10001, 'Al Noor', null],
        ['', 285061, 'Al Noor', null],
        ['Other site', 700, 'Al Noor', null],
    ];
    $send = fn (bool $save) => $this->post('/api/v1/manpower/supplier-workers/import', ['project' => $this->p164->public_id, 'file' => workerFile($rows), 'save' => $save ? 1 : 0], ['Accept' => 'application/json'])->assertOk();

    $check = $send(false);
    expect($check->json('data'))->toMatchArray(['saved' => false, 'new' => 1, 'changed' => 0, 'same' => 1, 'problem_count' => 4])
        ->and($check->json('data.problems.*.row'))->toBe([5, 6, 7, 8])
        ->and(SupplierWorker::query()->count())->toBe(2);

    $send(true);
    expect(SupplierWorker::query()->where('punch_no', '285060')->value('trade'))->toBe('Mason')
        ->and(AttendanceWorkDay::query()->where('punch_no', '285060')->value('supplier_worker_id'))->not->toBeNull()
        ->and($send(true)->json('data'))->toMatchArray(['new' => 0, 'same' => 2]);

    $this->post('/api/v1/manpower/supplier-workers/import', ['project' => $this->p164->public_id, 'file' => workerFile([['Name', 'Trade'], ['A', 'B']]), 'save' => 0], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonPath('message', 'The first sheet has no column called Punch number, Supplier. Download the empty file and use its headings.');
    $this->get('/api/v1/manpower/supplier-workers/template.xlsx')->assertOk();
});

it('names supplier workers when new punches come in', function () {
    config(['attendance.erp_times' => false]);
    $this->travelTo('2026-12-23 06:00:00');
    SupplierWorker::query()->create(['company_id' => pivotCompany()->id, 'labour_supplier_id' => LabourSupplier::named(pivotCompany()->id, 'Al Noor')->id, 'project_id' => $this->p164->id, 'punch_no' => '285056', 'name' => 'Ravi']);
    app()->instance(PunchSource::class, new class implements PunchSource
    {
        public function today(): string
        {
            return '2026-12-23';
        }

        public function devices(string $since): array
        {
            return [['serial' => 'A', 'name' => 'Gate', 'area' => 'Workers', 'last_punch_at' => null, 'clock_wrong' => false]];
        }

        public function day(string $day): array
        {
            return $day === '2026-12-22' ? array_map(static fn (string $no): array => ['employee_no' => $no, 'serial' => 'A', 'punches' => 1, 'last_punch_at' => "{$day} 06:00:00"], ['285056', '999']) : [];
        }

        public function punches(string $day): array
        {
            return $day === '2026-12-22' ? [['employee_no' => '285056', 'serial' => 'A', 'at' => "{$day} 06:00:00"]] : [];
        }
    });
    $this->artisan('attendance:sync')->assertSuccessful();

    $row = AttendanceWorkDay::query()->sole();
    expect($row->supplierWorker?->name)->toBe('Ravi')->and($row->project_id)->toBe($this->p164->id)
        ->and($this->actingAs(User::query()->findOrFail($this->site->id))->getJson('/api/v1/attendance/daily')->json('sync.unknown_people'))->toBe(1);
});
