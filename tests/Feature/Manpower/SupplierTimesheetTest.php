<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Models\Employee;
use App\Models\LabourSupplier;
use App\Models\ManpowerMonth;
use App\Models\Project;
use App\Models\SupplierTimesheet;
use App\Models\SupplierWorker;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->travelTo('2027-01-02 06:00:00'); // 10:00 in Dubai
    $this->company = pivotCompany()->id;
    $this->site = Project::factory()->create(['company_id' => $this->company, 'code' => 'P164']);
    $this->other = Project::factory()->create(['company_id' => $this->company, 'code' => 'P165']);
    $this->timekeeper = userWith(['manpower.correct'], $this->site);
    $this->head = userWith(['manpower.month'], $this->site);
    $this->supplier = LabourSupplier::query()->create(['company_id' => $this->company, 'name' => 'Demo Supplier']);
    $this->own = Employee::factory()->create([
        'company_id' => $this->company, 'employee_no' => '101', 'full_name' => 'Own One', 'contract_type' => ContractType::Labour, 'current_project_id' => $this->site->id,
    ]);
    foreach (['285001', '285002'] as $no) {
        $this->{"w{$no}"} = SupplierWorker::query()->create([
            'company_id' => $this->company, 'labour_supplier_id' => $this->supplier->id, 'project_id' => $this->site->id, 'punch_no' => $no, 'name' => "Hired {$no}",
        ]);
    }
});

/** @param array<string, mixed> $over */
function monthDay(Employee|SupplierWorker $who, int $day, array $over = []): void
{
    $employee = $who instanceof Employee;
    $date = sprintf('2026-12-%02d', $day);
    DB::table('attendance_work_days')->insert([
        'public_id' => (string) Str::ulid(), 'company_id' => $who->company_id, 'punch_no' => $employee ? $who->employee_no : $who->punch_no,
        'employee_id' => $employee ? $who->id : null, 'supplier_worker_id' => $employee ? null : $who->id, 'project_id' => test()->site->id,
        'work_date' => $date, 'shift' => 'day', 'in_at' => "{$date} 02:00:00", 'out_at' => "{$date} 12:00:00", 'minutes' => 600,
        'punches' => 2, 'is_incomplete' => false, ...$over,
    ]);
}

/** @param list<list<int|float|string|null>> $rows */
function timesheetFile(array $rows): UploadedFile
{
    $book = new Spreadsheet;
    $book->getActiveSheet()->fromArray([['Demo Supplier LLC'], ['Punch number', 'Name', ...range(1, 31), 'Total'], ...$rows], null, 'A1', true);
    $path = tempnam(sys_get_temp_dir(), 'sheet').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'december.xlsx', null, null, true);
}

/**
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function month(string $method, string $path, User $user, array $data = []): TestResponse
{
    $data = ['project' => test()->site->public_id, 'month' => '2026-12', ...$data];
    $url = "/api/v1/manpower/{$path}";

    return $method === 'GET' ? test()->actingAs($user)->getJson($url.'?'.http_build_query($data)) : test()->actingAs($user)->postJson($url, $data);
}

/** @param list<list<int|float|string|null>> $rows */
function upload(array $rows, bool $save = true): TestResponse
{
    return month('POST', 'timesheets', test()->timekeeper, ['supplier' => test()->supplier->public_id, 'file' => timesheetFile($rows), 'save' => $save ? '1' : '0']);
}

it('compares a timesheet with the attendance day by day', function () {
    monthDay($this->w285001, 1);
    monthDay($this->w285001, 2, ['project_id' => $this->other->id]); // worked elsewhere
    monthDay($this->w285001, 3);
    monthDay($this->w285001, 4, ['out_at' => null, 'minutes' => null, 'is_incomplete' => true]);
    monthDay($this->w285001, 5);
    monthDay($this->w285002, 1);

    $rows = [['285001', 'Hired', 10.5, 10, 12, 8, null, 0], ['999999', 'Nobody', 8]];
    upload($rows, false)->assertOk()->assertJsonPath('data.saved', false)->assertJsonPath('data.workers', 2)->assertJsonPath('data.man_days', 5)
        ->assertJsonPath('data.minutes', 2910)->assertJsonPath('data.differences', 3)->assertJsonPath('data.replaces', false);
    expect(SupplierTimesheet::query()->count())->toBe(0);
    month('GET', 'timesheets', $this->timekeeper)->assertJsonPath('data.suppliers.0.timesheet', null)->assertJsonPath('data.suppliers.0.open', 0);

    upload($rows)->assertOk()->assertJsonPath('data.saved', true);
    $s = month('GET', 'timesheets', $this->timekeeper)->assertOk()->assertJsonCount(1, 'data.suppliers')->json('data.suppliers.0');

    expect([$s['supplier'], $s['timesheet']['file'], $s['workers'], $s['open'], $s['theirs'], $s['ours']])
        ->toBe(['Demo Supplier', 'december.xlsx', 3, 3, ['days' => 5, 'minutes' => 2910], ['days' => 5, 'minutes' => 2400]])
        ->and(array_map(fn (array $d) => [$d['day'], $d['kind'], $d['theirs'], $d['ours'], $d['elsewhere']], $s['people'][0]['differences']))->toBe([
            [2, 'no_punch', 600, null, 'P165'], [3, 'more_hours', 720, 600, null], [4, 'no_out', 480, null, null], [5, 'not_in_timesheet', null, 600, null],
        ])
        ->and($s['people'][1]['differences'][0]['kind'])->toBe('not_in_timesheet')
        ->and([$s['people'][2]['name'], $s['people'][2]['note']])->toBe(['Nobody', 'This number is not in the list of supplier workers.']);
});

it('saves nothing when the file has a problem', function () {
    $data = upload([['285001', 'A', 'P', 25], ['285001', 'A', 8], ['', 'Total', 8]])->assertOk()->json('data');

    expect($data['saved'])->toBeFalse()->and(array_column($data['problems'], 'row'))->toBe([3, 3, 4, 5])
        ->and($data['problems'][0]['message'])->toContain('"P" on day 1')
        ->and($data['problems'][2]['message'])->toContain('already in row 3')
        ->and(SupplierTimesheet::query()->count())->toBe(0);

    month('POST', 'timesheets', $this->timekeeper, ['month' => '2027-01', 'supplier' => $this->supplier->public_id, 'file' => timesheetFile([['285001', 'A', 8, null, 8]]), 'save' => '1'])
        ->assertJsonPath('data.problems.0.message', 'Day 3 has not come yet, but it has hours.');
});

it('keeps a reason only while the differences stay the same', function () {
    monthDay($this->w285001, 1);
    upload([['285001', 'A', 10, 10]]);
    $settle = ['supplier' => $this->supplier->public_id, 'punch_no' => '285001', 'differences' => 1, 'reason' => 'Agreed with the supplier'];

    month('POST', 'timesheets/settle', $this->timekeeper, [...$settle, 'differences' => 2])->assertJsonValidationErrors('punch_no');
    month('POST', 'timesheets/settle', $this->timekeeper, [...$settle, 'reason' => ''])->assertJsonValidationErrors('reason');
    month('POST', 'timesheets/settle', $this->timekeeper, $settle)->assertNoContent();
    month('GET', 'timesheets', $this->timekeeper)->assertJsonPath('data.suppliers.0.open', 0)->assertJsonPath('data.suppliers.0.settled', 1)
        ->assertJsonPath('data.suppliers.0.people.0.settled.by', $this->timekeeper->name);

    // The same file again changes nothing; another one opens it again.
    upload([['285001', 'A', 10, 10]])->assertJsonPath('data.replaces', true);
    month('GET', 'timesheets', $this->timekeeper)->assertJsonPath('data.suppliers.0.settled', 1);
    upload([['285001', 'A', 10, 9]]);
    month('GET', 'timesheets', $this->timekeeper)->assertJsonPath('data.suppliers.0.open', 1);
    expect(SupplierTimesheet::query()->count())->toBe(1)->and(SupplierTimesheet::withTrashed()->count())->toBe(3);
});

it('confirms a month only after the supplier differences are settled, and then closes it', function () {
    monthDay($this->own, 1);
    monthDay($this->w285001, 1);
    upload([['285001', 'A', 10, 10]]);
    $seen = ['man_days' => 2, 'minutes' => 1200];

    month('GET', 'month', $this->head)->assertOk()->assertJsonPath('data.confirmation', null)->assertJsonPath('data.own', ['people' => 1, 'minutes' => 600])
        ->assertJsonPath('data.open', ['teams_sent' => 0, 'teams_returned' => 0, 'teams_not_sent' => 0, 'no_hours' => 0, 'no_team' => 2, 'no_timesheet' => [], 'differences' => 1])
        ->assertJsonMissingPath('data.people')->assertJsonMissingPath('data.suppliers.0.people');
    month('GET', 'month/export.xlsx', $this->head)->assertUnprocessable();
    month('POST', 'month/confirm', $this->head, [...$seen, 'note' => 'ok'])->assertUnprocessable()->assertJsonPath('message', "Settle the differences with the suppliers' timesheets first.");
    month('POST', 'timesheets/settle', $this->timekeeper, ['supplier' => $this->supplier->public_id, 'punch_no' => '285001', 'differences' => 1, 'reason' => 'Agreed'])->assertNoContent();
    month('POST', 'month/confirm', $this->head, $seen)->assertUnprocessable()->assertJsonPath('message', 'Some things are still open. Write why the month can be confirmed anyway.');
    month('POST', 'month/confirm', $this->head, [...$seen, 'minutes' => 1, 'note' => 'ok'])->assertJsonValidationErrors('man_days');
    month('POST', 'month/confirm', $this->head, [...$seen, 'month' => '2027-01', 'note' => 'ok'])->assertJsonValidationErrors('month');
    month('POST', 'month/confirm', $this->head, [...$seen, 'note' => 'Teams start in January'])->assertOk()
        ->assertJsonPath('data.confirmation.by', $this->head->name)->assertJsonPath('data.confirmation.now', null);

    // Closed: no timesheet, reason, correction or second confirmation.
    upload([['285001', 'A', 10]])->assertUnprocessable();
    month('POST', 'month/confirm', $this->head, [...$seen, 'note' => 'again'])->assertUnprocessable();
    $this->actingAs($this->timekeeper)->postJson('/api/v1/manpower/problems', [
        'project' => $this->site->public_id, 'date' => '2026-12-01', 'punch_no' => '101', 'kind' => 'no_team', 'reason' => 'Watchman',
    ])->assertUnprocessable()->assertJsonPath('message', 'This month is confirmed, so it cannot be changed. The person who confirms months can open it again under Monthly record.');

    // A late punch does not change the record that was confirmed.
    monthDay($this->own, 2);
    month('GET', 'month', $this->head)->assertJsonPath('data.own.people', 1)->assertJsonPath('data.confirmation.now.own.people', 2);

    month('POST', 'month/reopen', $this->head, ['reason' => 'A late punch'])->assertOk()
        ->assertJsonPath('data.confirmation', null)->assertJsonPath('data.own.people', 2)->assertJsonPath('data.reopened.0.reason', 'A late punch');
    upload([['285001', 'A', 10]])->assertOk();
    expect(ManpowerMonth::query()->count())->toBe(1);
});

it('gives the final report as Excel from the confirmed record', function () {
    monthDay($this->own, 1);
    monthDay($this->w285001, 1);
    monthDay($this->w285001, 31, ['out_at' => null, 'minutes' => null, 'is_incomplete' => true]);
    upload([['285001', 'A', 10, 10, ...array_fill(0, 28, null), 10]]);
    month('POST', 'timesheets/settle', $this->timekeeper, ['supplier' => $this->supplier->public_id, 'punch_no' => '285001', 'differences' => 2, 'reason' => '=Agreed']);
    month('POST', 'month/confirm', $this->head, ['man_days' => 3, 'minutes' => 1200, 'note' => 'Fine'])->assertOk();

    $response = $this->actingAs($this->timekeeper)->get('/api/v1/manpower/month/export.xlsx?'.http_build_query(['project' => $this->site->public_id, 'month' => '2026-12']))->assertOk();
    $book = IOFactory::load($response->baseResponse->getFile()->getPathname());
    expect($book->getSheetNames())->toBe(['Month', 'Suppliers', 'Pivot labour', 'Supplier labour', 'Differences']);
    $text = fn (string $sheet) => collect($book->getSheetByName($sheet)->toArray())->flatten()->filter(fn ($v) => $v !== null)->map(strval(...))->all();
    expect($text('Month'))->toContain('Month: December 2026', 'Note: Fine', 'Total man-days')
        ->and($text('Supplier labour'))->toContain('Hired 285001', 'P')
        ->and($text('Differences'))->toContain('=Agreed', 'No punch', 'Out punch missing');
});

it('gives an empty file with the workers of the supplier and the days of the month', function () {
    $response = $this->actingAs($this->timekeeper)->get('/api/v1/manpower/timesheets/template.xlsx?'.http_build_query([
        'project' => $this->site->public_id, 'month' => '2026-11', 'supplier' => $this->supplier->public_id,
    ]))->assertOk();
    $rows = IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
    expect($rows[0])->toBe(['Punch number', 'Name', ...array_map(strval(...), range(1, 30))])->and(array_slice($rows[1], 0, 2))->toBe(['285001', 'Hired 285001']);
});

it('keeps timesheets and months to the right people and projects', function () {
    $viewer = userWith(['manpower.view'], $this->site);
    month('GET', 'timesheets', userWith(['manpower.team'], $this->site))->assertForbidden();
    month('GET', 'timesheets', $viewer, ['project' => $this->other->public_id])->assertJsonValidationErrors('project');
    month('POST', 'timesheets/settle', $viewer)->assertForbidden();
    month('POST', 'month/confirm', $this->timekeeper)->assertForbidden();
    month('POST', 'month/reopen', $this->head, ['project' => $this->other->public_id, 'reason' => 'x'])->assertJsonValidationErrors('project');
    month('GET', 'timesheets/options', $viewer)->assertJsonPath('data.change', [])->assertJsonPath('data.suppliers.0.name', 'Demo Supplier');
    month('GET', 'month/options', $this->head)->assertJsonPath('data.confirm', [$this->site->public_id]);
});
