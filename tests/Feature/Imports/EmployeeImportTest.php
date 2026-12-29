<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\HelmetTag;
use App\Models\ImportBatch;
use App\Models\ImportRowError;
use App\Models\Nationality;
use App\Models\Position;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/*
| A 20-row sample shaped like the real HR list: sheet "Proposed Database of
| Induction", title rows on top, headers on row 4, data from row 5, double
| spaces in names, a duplicated employee number (like 63828) and a bad row.
*/

/**
 * @param  list<list<mixed>>  $rows
 * @param  list<string>|null  $headers
 */
function hrWorkbook(array $rows, ?array $headers = null, string $sheet = 'Proposed Database of Induction'): UploadedFile
{
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle($sheet);
    $ws->setCellValue('A1', 'PIVOT ENGINEERING & GENERAL CONTRACTING');
    $ws->setCellValue('A2', 'HR list dated 9-12-2026');
    $ws->fromArray($headers ?? ['S.No', 'Employee ID', 'Employee Name', 'Contract Type', 'Department', 'Position Name', 'Location Name'], null, 'A4');
    $ws->fromArray($rows, null, 'A5', true);
    $book->createSheet()->setTitle('Selection lists')->setCellValue('A1', 'Yes');

    $path = tempnam(sys_get_temp_dir(), 'hr').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'HR list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @return list<list<mixed>> */
function sampleRows(): array
{
    $rows = [];
    for ($i = 1; $i <= 16; $i++) {
        $rows[] = [$i, 60000 + $i, "Worker  {$i}   Name", $i % 4 === 0 ? 'Staff' : 'Labour', null, $i % 2 ? 'Steel Fixer' : 'Mason', 'P172C - Saadiyat Villas'];
    }
    $rows[] = [17, 63828, 'Duplicate One', 'Labour', null, 'Mason', 'P172C'];
    $rows[] = [18, 63828, 'Duplicate Two', 'Labour', null, 'Mason', 'P172C'];
    $rows[] = [19, 60019, 'Bad Contract', 'Temporary', null, 'Mason', 'P172C'];
    $rows[] = [20, 60020, 'New Site Worker', 'LABOUR', null, 'Foreman', 'P999 - Corniche Tower'];

    return $rows;
}

function importer(): User
{
    $user = activeUser();
    assignRole($user, makeRole([...EMPLOYEES_VIEW, 'employees.list.import'], 'Importer '.uniqid()));

    return $user;
}

beforeEach(function () {
    Storage::fake('local');
    $this->p172 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C', 'name' => 'Saadiyat Villas']);
    Position::query()->create(['title' => 'Steel Fixer']);
    Position::query()->create(['title' => 'Mason']);
});

it('previews a 20-row file without writing employees', function () {
    $user = importer();

    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook(sampleRows())], ['Accept' => 'application/json'])
        ->assertAccepted()->json('data.id');

    $batch = $this->actingAs($user)->getJson("/api/v1/imports/{$id}")->assertOk()->json('data');

    expect($batch['status'])->toBe('previewed')
        ->and($batch['summary']['sheet'])->toBe('Proposed Database of Induction')
        ->and($batch['summary']['mapping'])->toMatchArray(['employee_no' => 1, 'full_name' => 2, 'contract_type' => 3, 'department' => 4, 'position' => 5, 'project' => 6])
        ->and($batch['total_rows'])->toBe(20)
        ->and($batch['summary']['valid_rows'])->toBe(17)
        ->and($batch['summary']['invalid_rows'])->toBe(3)
        ->and($batch['summary']['duplicates'])->toBe([['employee_no' => '63828', 'rows' => [21, 22]]])
        ->and($batch['summary']['new_projects'])->toBe([['text' => 'P999 - Corniche Tower', 'code' => 'P999', 'name' => 'Corniche Tower', 'rows' => 1]])
        ->and($batch['summary']['new_positions'])->toBe([['title' => 'Foreman', 'rows' => 1]])
        ->and($batch['summary']['preview'][0]['full_name'])->toBe('Worker 1 Name')
        ->and(Employee::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('imports the confirmed file: upsert, assignment + helmet tag per new employee, bad rows to the error report', function () {
    $user = importer();
    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook(sampleRows())], ['Accept' => 'application/json'])->json('data.id');

    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true])
        ->assertAccepted();

    $batch = $this->actingAs($user)->getJson("/api/v1/imports/{$id}")->json('data');
    expect($batch['status'])->toBe('completed')
        ->and($batch['ok_rows'])->toBe(17)
        ->and($batch['failed_rows'])->toBe(3)
        ->and($batch['progress'])->toBe(100)
        ->and($batch['summary']['result'])->toBe(['created' => 17, 'updated' => 0, 'unchanged' => 0, 'transferred' => 0, 'failed' => 3, 'incomplete' => 0]);

    $employees = Employee::query()->withoutGlobalScopes();
    expect($employees->count())->toBe(17)
        ->and(Employee::query()->withoutGlobalScopes()->where('employee_no', '60001')->value('full_name'))->toBe('Worker 1 Name')
        ->and(Employee::query()->withoutGlobalScopes()->where('employee_no', '63828')->exists())->toBeFalse()
        ->and(EmployeeAssignment::query()->whereNull('end_date')->count())->toBe(17)
        ->and(HelmetTag::query()->active()->count())->toBe(17)
        ->and(Project::query()->where('code', 'P999')->value('name'))->toBe('Corniche Tower')
        ->and(Employee::query()->withoutGlobalScopes()->where('employee_no', '60001')->value('created_by'))->toBe($user->id);

    $errors = ImportRowError::query()->orderBy('row_no')->get();
    expect($errors->pluck('row_no')->all())->toBe([21, 22, 23])
        ->and($errors[0]->message)->toContain('appears 2 times')
        ->and($errors[2]->message)->toBe('"Temporary" is not Labour or Staff.')
        ->and($errors[2]->row_data)->toMatchArray(['employee_no' => '60019', 'contract_type' => 'Temporary']);

    // Error report download (logged as an export).
    $this->actingAs($user)->get("/api/v1/imports/{$id}/errors")
        ->assertOk()
        ->assertHeader('content-disposition', "attachment; filename=import-errors-{$id}.xlsx");
    expect(SensitiveAccessLog::query()->where('action', 'export')->count())->toBe(1);
});

it('is safe to re-import: updates changed rows and transfers moved employees', function () {
    $user = importer();
    $run = function (array $rows) use ($user): array {
        $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook($rows)], ['Accept' => 'application/json'])->json('data.id');
        $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true]);

        return ImportBatch::query()->where('public_id', $id)->firstOrFail()->summary['result'];
    };

    $run([[1, 50001, 'Ali Raza', 'Labour', null, 'Mason', 'P172C'], [2, 50002, 'Omar Farooq', 'Labour', null, 'Mason', 'P172C']]);
    $result = $run([[1, 50001, 'Ali  Raza', 'Labour', null, 'Mason', 'P172C'], [2, 50002, 'Omar Farooq', 'Staff', null, 'Mason', 'P191 - Al Reem Tower']]);

    expect($result)->toBe(['created' => 0, 'updated' => 1, 'unchanged' => 1, 'transferred' => 1, 'failed' => 0, 'incomplete' => 0]);
    $omar = Employee::query()->withoutGlobalScopes()->where('employee_no', '50002')->firstOrFail();
    expect($omar->contract_type->value)->toBe('STAFF')
        ->and($omar->currentProject?->code)->toBe('P191')
        ->and($omar->assignments()->count())->toBe(2)
        ->and($omar->helmetTags()->count())->toBe(1);
});

it('does not create projects or positions unless the user confirms that', function () {
    $user = importer();
    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook(sampleRows())], ['Accept' => 'application/json'])->json('data.id');

    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => false, 'create_positions' => false]);

    expect(Project::query()->where('code', 'P999')->exists())->toBeFalse()
        ->and(Position::query()->where('title', 'Foreman')->exists())->toBeFalse()
        ->and(ImportRowError::query()->where('row_no', 24)->pluck('message')->all())
        ->toBe(['Unknown project "P999 - Corniche Tower".', 'Unknown position "Foreman".']);
});

it('lets the user fix the column mapping and re-run the preview', function () {
    $user = importer();
    $headers = ['No', 'Staff Number', 'Worker', 'Contract Type', 'Trade', 'Site'];
    $file = hrWorkbook([[1, 40001, 'Bilal Ahmed', 'Labour', 'Mason', 'P172C']], $headers, 'Sheet1');

    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => $file], ['Accept' => 'application/json'])->json('data.id');
    $summary = $this->actingAs($user)->getJson("/api/v1/imports/{$id}")->json('data.summary');
    expect($summary['sheet'])->toBe('Sheet1')
        ->and($summary['missing_required'])->toBe(['employee_no'])
        ->and($summary['ready'])->toBeFalse();

    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true])
        ->assertUnprocessable();

    $mapping = ['employee_no' => 1, 'full_name' => 2, 'contract_type' => 3, 'position' => 4, 'project' => 5, 'department' => null, 'nationality' => null, 'blood_group' => null, 'date_of_birth' => null, 'joining_date' => null];
    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/analyse", ['mapping' => $mapping])->assertAccepted();

    expect($this->actingAs($user)->getJson("/api/v1/imports/{$id}")->json('data.summary'))
        ->toMatchArray(['ready' => true, 'valid_rows' => 1, 'missing_required' => []]);
});

/** Headings on row 1 and lookups written as formulas, as the ERP-filled HR list has them. */
function erpFilledWorkbook(): UploadedFile
{
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle('Sheet1');
    $ws->fromArray(['Employee ID', 'Name ', 'Contract Type', 'Date of Birth', 'Nationality', 'Blood Group', 'Department', 'Position Name', 'Location Name'], null, 'A1');
    $ws->fromArray([
        [70001, 'First Row Worker', 'LABOUR', 32874, 'IND', 0, 'OPERATIONS MANAGEMENT', 'MASON', 'P172C'],
        [70002, 'Formula Worker', 'LABOUR', '=Lookup!A1', '=Lookup!B1', 0, '=Lookup!C1', 'MASON', 'P172C'],
        [70003, 'Not Found Worker', 'STAFF', '=NA()', '=NA()', '=NA()', '=NA()', 'MASON', 'P172C'],
        [70004, 'Unclear Code Worker', 'STAFF', 32874, 'CAM', 0, 'CEO OFFICE', 'MASON', 'P172C'],
    ], null, 'A2', true);
    $book->createSheet()->setTitle('Lookup')->fromArray([32874, 'NEP', 'CEO OFFICE'], null, 'A1');

    $path = tempnam(sys_get_temp_dir(), 'hr').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'Testing.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

it('imports a list with headings on row 1, formula cells, country codes and new departments', function () {
    $india = Nationality::query()->create(['iso2' => 'IN', 'name' => 'India']);
    $nepal = Nationality::query()->create(['iso2' => 'NP', 'name' => 'Nepal']);
    $user = importer();

    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => erpFilledWorkbook()], ['Accept' => 'application/json'])->assertAccepted()->json('data.id');
    expect($this->actingAs($user)->getJson("/api/v1/imports/{$id}")->json('data.summary'))
        ->toMatchArray([
            'header_row' => 1, 'total_rows' => 4, 'valid_rows' => 4, 'incomplete_rows' => 1, 'ready' => true,
            'new_departments' => [['name' => 'CEO OFFICE', 'rows' => 2], ['name' => 'OPERATIONS MANAGEMENT', 'rows' => 1]],
            'warnings' => [['column' => 'Nationality', 'message' => 'Unknown nationality "CAM".', 'rows' => 1]],
        ]);
    expect(Department::query()->count())->toBe(0);

    // An older screen does not send create_departments: they are created.
    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true])->assertAccepted();

    $by = Employee::query()->withoutGlobalScopes()->with('department')->get()->keyBy('employee_no');
    expect($by->keys()->sort()->values()->all())->toEqual(['70001', '70002', '70003', '70004'])
        ->and($by['70001']->nationality_id)->toBe($india->id)
        ->and($by['70001']->department->name)->toBe('OPERATIONS MANAGEMENT')
        ->and($by['70001']->blood_group)->toBeNull()
        ->and($by['70002']->nationality_id)->toBe($nepal->id)
        ->and($by['70002']->department->name)->toBe('CEO OFFICE')
        ->and($by['70002']->date_of_birth->toDateString())->toBe('1990-01-01')
        ->and($by['70003']->nationality_id)->toBeNull()
        ->and($by['70003']->department_id)->toBeNull()
        ->and($by['70003']->date_of_birth)->toBeNull()
        ->and($by['70004']->nationality_id)->toBeNull()
        ->and(ImportRowError::query()->get(['message', 'row_skipped'])->toArray())->toBe([['message' => 'Unknown nationality "CAM".', 'row_skipped' => false]]);
});

it('does not create departments when the user says no', function () {
    $user = importer();
    $row = [1, 40001, 'Bilal Ahmed', 'Labour', 'IT', 'Mason', 'P172C'];
    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook([$row])], ['Accept' => 'application/json'])->json('data.id');
    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true, 'create_departments' => false])->assertAccepted();

    expect(Department::query()->count())->toBe(0)
        ->and(Employee::query()->withoutGlobalScopes()->where('employee_no', '40001')->firstOrFail()->department_id)->toBeNull()
        ->and(ImportRowError::query()->pluck('message')->all())->toBe(['Unknown department "IT".']);
});

it('does not start an import in which every row has a problem', function () {
    $user = importer();
    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook([[1, 40001, 'Bilal Ahmed', 'Temporary', null, 'Mason', 'P172C']])], ['Accept' => 'application/json'])->json('data.id');

    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true])->assertUnprocessable();
});

it('writes formulas from the uploaded file as plain text in the error report', function () {
    $user = importer();
    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook(sampleRows())], ['Accept' => 'application/json'])->json('data.id');
    $formula = '=VLOOKUP(A1063,[1]Sheet1!$A$2:$I$17260,9,0)';
    ImportRowError::query()->create([
        'import_batch_id' => ImportBatch::query()->where('public_id', $id)->value('id'),
        'row_no' => 1063, 'column' => 'Department', 'message' => 'Unknown department.', 'row_data' => ['department' => $formula],
    ]);

    $file = $this->actingAs($user)->get("/api/v1/imports/{$id}/errors")->assertOk()->baseResponse->getFile();
    $cell = IOFactory::load($file->getPathname())->getActiveSheet()->getCell('J2');
    expect($cell->isFormula())->toBeFalse()->and($cell->getValue())->toBe($formula);
});

/**
 * Any layout: several sheets, each a list of rows from A1.
 *
 * @param  array<string, list<list<mixed>>>  $sheets
 */
function anyWorkbook(array $sheets): UploadedFile
{
    $book = new Spreadsheet;
    $book->removeSheetByIndex(0);
    foreach ($sheets as $title => $rows) {
        $book->createSheet()->setTitle($title)->fromArray($rows, null, 'A1', true);
    }
    $path = tempnam(sys_get_temp_dir(), 'any').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'Any.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** Uploads a file and returns [batch id, preview summary]. */
function previewOf(User $user, UploadedFile $file): array
{
    $id = test()->actingAs($user)->post('/api/v1/imports', ['file' => $file], ['Accept' => 'application/json'])->assertAccepted()->json('data.id');

    return [$id, summaryOf($user, $id)];
}

function summaryOf(User $user, string $id): array
{
    return test()->actingAs($user)->getJson("/api/v1/imports/{$id}")->assertOk()->json('data.summary');
}

function confirmImport(User $user, string $id): void
{
    test()->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true])->assertAccepted();
}

function importedEmployee(string $no): Employee
{
    return Employee::query()->withoutGlobalScopes()->where('employee_no', $no)->firstOrFail();
}

it('finds the sheet and the heading row by their headings, wherever they are', function () {
    $user = importer();
    [$id, $summary] = previewOf($user, anyWorkbook([
        'Notes' => [['Read me first', 'Second note', 'Third note']],
        'Staff' => [['Company list'], [], ['Site', 'Designation', 'Emp No', 'Contract', 'Worker Name'], ['P172C', 'Mason', 81001, 'Labour', 'Any Order']],
    ]));

    expect($summary)->toMatchArray(['sheets' => ['Notes', 'Staff'], 'sheet' => 'Staff', 'header_row' => 3, 'valid_rows' => 1]);
    confirmImport($user, $id);
    expect(importedEmployee('81001')->full_name)->toBe('Any Order');
});

it('lets the user choose the sheet, the heading row, or that there are no headings', function () {
    $user = importer();
    [$id] = previewOf($user, anyWorkbook([
        'A' => [['Emp No', 'Name'], [1, 'Wrong sheet']],
        'B' => [[82001, 'No Headings', 'Labour', 'P172C']],
    ]));
    $url = "/api/v1/imports/{$id}/analyse";

    $this->actingAs($user)->postJson($url, ['sheet' => 'Missing'])->assertAccepted();
    expect(summaryOf($user, $id)['error'])->toContain('no sheet called');

    $this->actingAs($user)->postJson($url, ['sheet' => 'B', 'header_row' => 0])->assertAccepted();
    expect(summaryOf($user, $id))->toMatchArray(['header_row' => 0, 'missing_required' => ['employee_no']])
        ->and(array_column(summaryOf($user, $id)['headers'], 'label'))->toBe(['Column A', 'Column B', 'Column C', 'Column D']);

    $this->actingAs($user)->postJson($url, ['sheet' => 'B', 'header_row' => 0, 'mapping' => ['employee_no' => 0, 'full_name' => 1, 'contract_type' => 2, 'project' => 3]])->assertAccepted();
    expect(summaryOf($user, $id))->toMatchArray(['total_rows' => 1, 'valid_rows' => 1]);
    confirmImport($user, $id);
    expect(importedEmployee('82001')->full_name)->toBe('No Headings');
});

it('updates known employees from a file with only a few columns, and says what a new one lacks', function () {
    $user = importer();
    [$id] = previewOf($user, hrWorkbook([[1, 83001, 'Known Worker', 'Labour', null, 'Mason', 'P172C']]));
    confirmImport($user, $id);

    [$id, $summary] = previewOf($user, anyWorkbook(['S' => [['Emp ID', 'Passport No', 'DOB'], [83001, 'ab 1234567', '25/08/1990'], [83002, 'CD7654321', null]]]));
    expect($summary)->toMatchArray(['valid_rows' => 1, 'invalid_rows' => 1, 'existing_employees' => 1, 'new_employees' => 0])
        ->and($summary['errors_sample'][0]['message'])->toBe('Full name is empty. A new employee needs it.');
    confirmImport($user, $id);

    $employee = importedEmployee('83001');
    expect($employee->full_name)->toBe('Known Worker')
        ->and($employee->currentProject->code)->toBe('P172C')
        ->and($employee->date_of_birth->toDateString())->toBe('1990-08-25')
        ->and($employee->identityDocuments()->sole()->doc_number)->toBe('AB 1234567');
});

it('matches unknown values the way the user chose', function () {
    $user = importer();
    $cameroon = Nationality::query()->create(['iso2' => 'CM', 'name' => 'Cameroon']);
    $mason = Position::query()->where('title', 'Mason')->firstOrFail();
    $rows = [['Emp No', 'Name', 'Contract', 'Site', 'Trade', 'Nationality', 'Designation'], [84001, 'Choice Worker', 'Daily', 'Bali Site', 'x', 'CAM', 'MASSON'], [84002, 'Second Worker', 'Daily', 'Bali Site', 'x', 'ZZZ', 'MASSON']];
    [$id, $summary] = previewOf($user, anyWorkbook(['S' => $rows]));

    expect($summary['ready'])->toBeFalse() // "Daily" is no contract type
        ->and(collect($summary['unknown_values'])->map(fn ($v) => "{$v['field']}:{$v['text']}:{$v['rows']}")->sort()->values()->all())
        ->toBe(['contract_type:Daily:2', 'nationality:CAM:1', 'nationality:ZZZ:1', 'position:MASSON:2', 'project:Bali Site:2']);

    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/analyse", ['mapping' => $summary['mapping'], 'sheet' => 'S', 'header_row' => 1, 'choices' => [
        ['field' => 'contract_type', 'text' => 'Daily', 'value' => 'LABOUR'],
        ['field' => 'nationality', 'text' => 'CAM', 'value' => 'CM'],
        ['field' => 'nationality', 'text' => 'ZZZ', 'value' => null],
        ['field' => 'project', 'text' => 'Bali Site', 'value' => $this->p172->public_id],
        ['field' => 'position', 'text' => 'MASSON', 'value' => $mason->public_id],
    ]])->assertAccepted();
    expect(summaryOf($user, $id))->toMatchArray(['valid_rows' => 2, 'incomplete_rows' => 0, 'new_projects' => [], 'new_positions' => []]);
    confirmImport($user, $id);

    expect(importedEmployee('84001'))->nationality_id->toBe($cameroon->id)->position_id->toBe($mason->id)->current_project_id->toBe($this->p172->id)
        ->and(importedEmployee('84002')->nationality_id)->toBeNull()
        ->and(ImportRowError::query()->count())->toBe(0);
});

it('remembers how a layout was matched for the next file with the same headings', function () {
    $user = importer();
    $file = fn (int $no): UploadedFile => anyWorkbook(['S' => [['Report'], ['Kod', 'Naam', 'Qism', 'Jagah'], [$no, 'Remembered Worker', 'Daily', 'P172C']]]);
    [$id, $summary] = previewOf($user, $file(85001));
    expect($summary)->toMatchArray(['header_row' => 2, 'remembered' => false, 'missing_required' => ['employee_no']]);

    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/analyse", [
        'mapping' => ['employee_no' => 0, 'full_name' => 1, 'contract_type' => 2, 'project' => 3],
        'choices' => [['field' => 'contract_type', 'text' => 'Daily', 'value' => 'LABOUR']],
    ])->assertAccepted();
    confirmImport($user, $id);

    [$id, $summary] = previewOf($user, $file(85002));
    expect($summary)->toMatchArray(['header_row' => 2, 'remembered' => true, 'valid_rows' => 1]);
    confirmImport($user, $id);
    expect(importedEmployee('85002')->contract_type->value)->toBe('LABOUR');
});

it('imports ID documents and the emergency contact without ever writing an ID number to the report', function () {
    $user = importer();
    $headings = ['Emp No', 'Name', 'Contract Type', 'Site', "Passport No\n(Copy of passport to be saved with HSE)", 'Residence visa/permit No ', 'Emirates ID No', 'Medical insurance details', 'Emergency Contact Number(s)'];
    $row = fn (int $no, mixed ...$ids): array => [$no, "Worker {$no}", 'Labour', 'P172C', ...$ids];
    [$id] = previewOf($user, anyWorkbook(['S' => [
        $headings,
        $row(86001, 'N1234567', "201234567\t", '784-1990-1234567-1', 'UNDER PROCESS', '050 1234567 / 055 7654321'),
        $row(86002, 'N1234567', 0, 'SECRET#784', 'A3303400001', 'none'),
    ]]));
    confirmImport($user, $id);

    $first = importedEmployee('86001');
    $documents = $first->identityDocuments()->get()->keyBy(fn ($d) => $d->doc_type->value);
    expect($documents->map->doc_number->all())->toEqual(['passport' => 'N1234567', 'residence_visa' => '201234567', 'emirates_id' => '784-1990-1234567-1'])
        ->and(DB::table('employee_identity_documents')->where('id', $documents['passport']->id)->value('doc_number'))->not->toContain('N1234567')
        ->and($first->emergencyContacts()->sole())->phone->toBe('050 1234567')->alt_phone->toBe('055 7654321')->is_primary->toBeTrue()
        ->and($documents['passport']->created_by)->toBe($user->id)
        ->and(importedEmployee('86002')->identityDocuments()->sole()->doc_type->value)->toBe('medical_insurance');

    $batch = ImportBatch::query()->where('public_id', $id)->firstOrFail();
    $kept = json_encode([$batch->summary, ImportRowError::query()->get()->toArray()]);
    expect($kept)->not->toContain('N1234567')->not->toContain('SECRET#784')->not->toContain('201234567')
        ->and($batch->failed_rows)->toBe(0)
        ->and(ImportRowError::query()->where('row_no', 3)->orderBy('id')->pluck('message')->all())->toBe([
            'The number has a sign that is not allowed, or is too short or too long.',
            'Not every part is a phone number, or there are more than two.',
            'This number is already registered to employee 86001.',
        ]);

    // The same list again changes nothing; a renewed passport replaces the number.
    [$id] = previewOf($user, anyWorkbook(['S' => [$headings, $row(86001, 'P7654321', '201234567', '784199012345671', null, '0501234567')]]));
    confirmImport($user, $id);
    expect($first->identityDocuments()->count())->toBe(3)
        ->and($first->identityDocuments()->where('doc_type', 'passport')->sole()->doc_number)->toBe('P7654321')
        ->and($first->emergencyContacts()->count())->toBe(1);
});

it('rejects files that are not xlsx', function () {
    // A real file whose CONTENT is text: the check sniffs content, not the name.
    $path = tempnam(sys_get_temp_dir(), 'txt');
    file_put_contents($path, "employee,name\n1,Ali\n");

    $this->actingAs(importer())
        ->post('/api/v1/imports', ['file' => new UploadedFile($path, 'list.xlsx', null, null, true)], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('file');
});

it('requires employees.list.import company-wide', function () {
    $scoped = activeUser();
    assignRole($scoped, makeRole([...EMPLOYEES_VIEW, 'employees.list.import'], 'Site HR'), $this->p172);

    $this->actingAs($scoped)->post('/api/v1/imports', ['file' => hrWorkbook(sampleRows())], ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($scoped)->getJson('/api/v1/imports')->assertForbidden();
});

it('hides batches of another company', function () {
    $user = importer();
    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook(sampleRows())], ['Accept' => 'application/json'])->json('data.id');
    $batch = ImportBatch::query()->where('public_id', $id)->firstOrFail();
    $other = Company::factory()->create();
    $batch->forceFill(['company_id' => $other->id])->save();

    $this->actingAs($user)->getJson("/api/v1/imports/{$id}")->assertNotFound();
});
