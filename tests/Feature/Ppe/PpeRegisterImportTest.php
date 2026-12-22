<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A sheet shaped like the site form PR-029-01-F02: title rows, headers on row 6,
 * text dates as the sites type them, and a few rows with problems.
 */
function oldRegister(): UploadedFile
{
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle('Register-1');
    $ws->setCellValue('C1', 'Site PPE Register Summary');
    $ws->setCellValue('I1', 'Document No:');
    $ws->setCellValue('K1', 'PR-029-01-F02');
    $ws->fromArray(['Project No', 'Project Name', 'Tally No', 'Trade/ Position', 'Name', 'Date Issued', 'PPE Description', 'Qty', 'Size', 'Deductions', 'Reason'], null, 'A6');
    $rows = [
        /* 7 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '08.NOV.25', 'Reg Coveralls (CIVIL - dark Blue)', '1', 'XL', '', ''],
        /* 8 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '08.NOV.25', 'Reg Shoes', '1', '42', '', ''],
        /* 9 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '05.SEPT.26', 'Reg Shoes', '1', '44', '', ''],
        /* 10 */ ['P165', 'REEM HILLS', '30039', 'MASON', 'AMIT', '12.11.2026', 'Reg Helmet (Yellow)', '1', '', 'DEDUCTION', 'Missing (for Deductions)'],
        /* 11 */ ['P165', 'REEM HILLS', '99999', 'HELPER', 'NOBODY', '12.11.2026', 'Reg Shoes', '1', '42', '', ''],
        /* 12 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '29.FEB.26', 'Reg Shoes', '1', '42', '', ''],
        /* 13 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '01.12.2026', 'Mystery thing', '1', '', '', ''],
        /* 14 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '10.12.2026', 'Reg Helmet (Yellow)', '42', '', '', ''],
        /* 15 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '11.12.2026', 'Reg Helmet (Yellow)', '1', '', '50', 'Damage (for Deductions)'],
        /* 16 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '12.12.2026', 'Reg Helmet (Yellow)', '1', '', 'CHECK TALLY NO', ''],
        /* 17 */ ['P165', 'REEM HILLS', '29193', 'STEEL FIXER', 'RAVI', '20.12.2026', 'Reg Helmet (Yellow)', '1', '', '', ''],
    ];
    foreach ($rows as $r => $cells) {
        foreach ($cells as $c => $value) {
            if ($value !== '') {
                $ws->setCellValueExplicit([$c + 1, $r + 7], $value, DataType::TYPE_STRING);
            }
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'reg').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'P165 Site PPE Register.xlsx', null, null, true);
}

beforeEach(function () {
    Storage::fake('local');
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);
    $this->ravi = Employee::factory()->onProject($this->p1)->create(['employee_no' => '29193', 'full_name' => 'Ravi Kumar']);
    $this->amit = Employee::factory()->onProject($this->p2)->create(['employee_no' => '30039', 'full_name' => 'Amit Shah']);

    $this->helmet = PpeItem::query()->create(['name' => 'Reg helmet', 'unit' => 'NOS', 'sort_order' => 1]);
    $this->yellow = PpeItemVariant::query()->create(['ppe_item_id' => $this->helmet->id, 'colour' => 'Yellow', 'category' => 'labour']);
    $this->white = PpeItemVariant::query()->create(['ppe_item_id' => $this->helmet->id, 'colour' => 'White']);
    $this->shoes = PpeItem::query()->create(['name' => 'Reg shoes', 'unit' => 'PAIR', 'validity_days' => 180, 'sort_order' => 2]);
    $this->shoes42 = PpeItemVariant::query()->create(['ppe_item_id' => $this->shoes->id, 'size' => '42', 'category' => 'labour']);
    PpeItemVariant::query()->create(['ppe_item_id' => $this->shoes->id, 'size' => '42', 'category' => 'staff']);
    $this->coverall = PpeItem::query()->create(['name' => 'Reg coverall', 'unit' => 'NOS', 'validity_days' => 180, 'sort_order' => 3]);
    $this->darkXl = PpeItemVariant::query()->create(['ppe_item_id' => $this->coverall->id, 'colour' => 'Civil dark blue', 'size' => 'XL']);
    PpeItemVariant::query()->create(['ppe_item_id' => $this->coverall->id, 'colour' => 'Civil dark blue', 'size' => 'L']);

    $this->officer = userWith(['employees.view', 'ppe.issue'], $this->p1);
});

/** Upload the register as the officer and return the batch id. */
function uploadRegister(): string
{
    return (string) test()->actingAs(test()->officer)
        ->post('/api/v1/ppe/register-imports', ['file' => oldRegister()], ['Accept' => 'application/json'])
        ->assertCreated()
        ->json('data.id');
}

/** Preview with the suggested columns and matches, plus any extra options. */
function analyseRegister(string $id, array $extra = []): array
{
    return test()->postJson("/api/v1/ppe/register-imports/{$id}/analyse", [
        'project' => test()->p1->public_id, 'sheet' => 'Register-1', 'header_row' => 6, ...$extra,
    ])->assertOk()->json('data');
}

it('finds the header row under the form\'s title and suggests the columns', function () {
    $id = uploadRegister();
    $data = $this->getJson("/api/v1/ppe/register-imports/{$id}")->assertOk()->json('data');

    expect($data['summary']['header_row'])->toBe(6)
        ->and($data['summary']['mapping'])->toBe([
            'employee_no' => 2, 'name' => 4, 'issued_on' => 5, 'item' => 6, 'qty' => 7,
            'size' => 8, 'deduction' => 9, 'reason' => 10, 'remarks' => null,
        ]);
});

it('cleans the rows, matches the PPE and reasons, and lists the problems', function () {
    $id = uploadRegister();
    $s = analyseRegister($id)['summary'];

    $descriptions = collect($s['descriptions'])->mapWithKeys(fn ($d) => [$d['text'] => [$d['item']['name'] ?? null, $d['colour'], $d['rows']]])->all();
    expect($descriptions)->toBe([
        'Reg Coveralls (CIVIL - dark Blue)' => ['Reg coverall', 'Civil dark blue', 1],
        'Reg Shoes' => ['Reg shoes', null, 4],
        'Reg Helmet (Yellow)' => ['Reg helmet', 'Yellow', 5],
        'Mystery thing' => [null, null, 1],
    ])
        ->and(collect($s['reason_texts'])->mapWithKeys(fn ($r) => [$r['text'] => $r['reason']['name'] ?? null])->all())
        ->toBe(['Missing (for Deductions)' => 'Missing', 'Damage (for Deductions)' => 'Damaged'])
        ->and($s['first_reason']['name'])->toBe('First issue')
        ->and($s['again_reason']['name'])->toBe('Replacement after normal use');

    expect(array_column($s['errors'], 'row'))->toBe([10, 11, 12, 13, 14, 17])
        ->and($s['errors'][0]['message'])->toContain('no amount')
        ->and($s['errors'][1]['message'])->toBe('Employee no 99999 is not in the app.')
        ->and($s['errors'][2]['message'])->toContain('"29.FEB.26" is not a date')
        ->and($s['errors'][3]['message'])->toContain('"Mystery thing" is not matched')
        ->and($s['errors'][4]['message'])->toContain('Quantity "42"')
        ->and($s['errors'][5]['message'])->toContain('in the future')
        ->and($s['counts'])->toMatchArray(['rows' => 5, 'issues' => 4, 'workers' => 1, 'pieces' => 5, 'deductions' => 1, 'already_in_app' => 0, 'errors' => 6])
        ->and($s['ready'])->toBeTrue();

    $preview = collect($s['preview'])->keyBy('row');
    expect([$preview[7]['issued_on'], $preview[7]['variant'], $preview[7]['reason']])->toBe(['2025-11-08', 'Civil dark blue, XL', 'First issue'])
        ->and([$preview[8]['variant'], $preview[8]['size']])->toBe(['Labour, 42', '42'])         // labour before staff
        ->and([$preview[9]['variant'], $preview[9]['size'], $preview[9]['reason']])->toBe([null, '44', 'Replacement after normal use'])
        ->and([$preview[15]['reason'], $preview[15]['deduction']])->toEqual(['Damaged', 50])
        ->and($preview[16]['reason'])->toBe('Replacement after normal use');                  // after row 15's helmet
});

it('takes the user\'s matches and the amount for deductions without one', function () {
    $id = uploadRegister();
    $s = analyseRegister($id, [
        'items' => [['key' => 'mystery thing', 'item' => $this->helmet->public_id, 'colour' => 'White']],
        'default_deduction' => 25,
    ])['summary'];

    $preview = collect($s['preview'])->keyBy('row');
    expect(array_column($s['errors'], 'row'))->toBe([11, 12, 14, 17])
        ->and([$preview[10]['reason'], $preview[10]['deduction']])->toEqual(['Missing', 25])
        ->and([$preview[13]['item'], $preview[13]['variant']])->toBe(['Reg helmet', 'White'])
        ->and(collect($s['descriptions'])->firstWhere('text', 'Mystery thing')['colours'])->toBe(['Yellow', 'White']);
});

it('imports into the chosen project, one issue per worker, day and reason, and skips them the next time', function () {
    $id = uploadRegister();
    analyseRegister($id, ['default_deduction' => 25]);

    $done = $this->postJson("/api/v1/ppe/register-imports/{$id}/confirm")->assertOk()->json('data');
    expect($done['status'])->toBe('completed')
        ->and($done['summary']['counts'])->toMatchArray(['issues' => 5, 'lines' => 6])
        ->and($done['summary'])->not->toHaveKey('options');

    $first = PpeIssue::query()->where('employee_id', $this->ravi->id)->whereDate('issued_on', '2025-11-08')->sole();
    $lines = PpeIssueItem::query()->where('ppe_issue_id', $first->id)->orderBy('ppe_item_id')->get();
    expect($first->project_id)->toBe($this->p1->id)
        ->and($first->reason?->name)->toBe('First issue')
        ->and($first->created_by)->toBe($this->officer->id)
        ->and($lines->map(fn ($l) => [$l->ppe_item_variant_id, $l->size, $l->expires_on?->toDateString()])->all())->toBe([
            [$this->shoes42->id, '42', '2026-05-07'],
            [$this->darkXl->id, 'XL', '2026-05-07'],
        ]);

    $amit = PpeIssue::query()->where('employee_id', $this->amit->id)->sole();
    expect($amit->project_id)->toBe($this->p1->id) // the register's project, not where Amit works now
        ->and((float) $amit->deduction_amount)->toBe(25.0);
    expect(PpeIssue::query()->whereDate('issued_on', '2026-12-12')->sole()->remarks)->toBe('CHECK TALLY NO');

    // The register shows them, and the same file a second time adds nothing.
    expect($this->actingAs(superAdmin())->getJson('/api/v1/ppe/register?project='.$this->p1->public_id)->json('totals.lines'))->toBe(6);
    $again = uploadRegister();
    expect(analyseRegister($again, ['default_deduction' => 25])['summary']['counts'])->toMatchArray(['rows' => 0, 'already_in_app' => 6])
        ->and($this->postJson("/api/v1/ppe/register-imports/{$again}/confirm")->assertUnprocessable()->json('message'))->toContain('Check the preview first');

    $this->postJson("/api/v1/ppe/register-imports/{$id}/confirm")->assertUnprocessable();
});

it('downloads the rows that could not be imported', function () {
    $id = uploadRegister();
    analyseRegister($id);

    $response = $this->get("/api/v1/ppe/register-imports/{$id}/errors.xlsx")->assertOk();
    $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();

    expect([$sheet->getCell('A1')->getValue(), $sheet->getCell('B1')->getValue(), $sheet->getCell('C1')->getValue()])
        ->toBe(['Row in file', 'Problem', 'Employee no (Tally No)'])
        ->and([$sheet->getCell('A3')->getValue(), $sheet->getCell('B3')->getValue(), $sheet->getCell('C3')->getValue()])
        ->toEqual([11, 'Employee no 99999 is not in the app.', '99999'])
        ->and($sheet->getCell('A8')->getValue())->toBeNull();
});

it('needs ppe.issue or hse.edit on the project, and keeps each import to its uploader', function () {
    $this->actingAs(userWith(['employees.view', 'ppe.view'], $this->p1))
        ->post('/api/v1/ppe/register-imports', ['file' => oldRegister()], ['Accept' => 'application/json'])
        ->assertForbidden();

    $id = uploadRegister();
    $this->postJson("/api/v1/ppe/register-imports/{$id}/analyse", ['project' => $this->p2->public_id, 'sheet' => 'Register-1', 'header_row' => 6])
        ->assertForbidden();
    $this->postJson("/api/v1/ppe/register-imports/{$id}/analyse", ['sheet' => 'Register-1', 'header_row' => 6])
        ->assertUnprocessable()->assertJsonValidationErrors('project');

    $this->actingAs(userWith(['employees.view', 'hse.edit'], $this->p1))->getJson("/api/v1/ppe/register-imports/{$id}")->assertNotFound();
    expect(ImportBatch::query()->count())->toBe(1);
});
