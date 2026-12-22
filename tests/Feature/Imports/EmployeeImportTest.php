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
    assignRole($user, makeRole(['employees.view', 'import.run'], 'Importer '.uniqid()));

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
        ->and($batch['summary']['result'])->toBe(['created' => 17, 'updated' => 0, 'unchanged' => 0, 'transferred' => 0, 'failed' => 3]);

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

    expect($result)->toBe(['created' => 0, 'updated' => 1, 'unchanged' => 1, 'transferred' => 1, 'failed' => 0]);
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
        ->and($summary['missing_required'])->toBe(['employee_no', 'full_name'])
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
            'header_row' => 1, 'total_rows' => 4, 'valid_rows' => 3, 'ready' => true,
            'new_departments' => [['name' => 'OPERATIONS MANAGEMENT', 'rows' => 1], ['name' => 'CEO OFFICE', 'rows' => 1]],
        ]);
    expect(Department::query()->count())->toBe(0);

    // An older screen does not send create_departments: they are created.
    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true])->assertAccepted();

    $by = Employee::query()->withoutGlobalScopes()->with('department')->get()->keyBy('employee_no');
    expect($by->keys()->sort()->values()->all())->toEqual(['70001', '70002', '70003'])
        ->and($by['70001']->nationality_id)->toBe($india->id)
        ->and($by['70001']->department->name)->toBe('OPERATIONS MANAGEMENT')
        ->and($by['70001']->blood_group)->toBeNull()
        ->and($by['70002']->nationality_id)->toBe($nepal->id)
        ->and($by['70002']->department->name)->toBe('CEO OFFICE')
        ->and($by['70002']->date_of_birth->toDateString())->toBe('1990-01-01')
        ->and($by['70003']->nationality_id)->toBeNull()
        ->and($by['70003']->department_id)->toBeNull()
        ->and($by['70003']->date_of_birth)->toBeNull()
        ->and(ImportRowError::query()->pluck('message')->all())->toBe(['Unknown nationality "CAM".']);
});

it('does not create departments when the user says no', function () {
    $user = importer();
    $row = [1, 40001, 'Bilal Ahmed', 'Labour', 'IT', 'Mason', 'P172C'];
    $id = $this->actingAs($user)->post('/api/v1/imports', ['file' => hrWorkbook([$row])], ['Accept' => 'application/json'])->json('data.id');
    $this->actingAs($user)->postJson("/api/v1/imports/{$id}/confirm", ['create_projects' => true, 'create_positions' => true, 'create_departments' => false])->assertAccepted();

    expect(Department::query()->count())->toBe(0)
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
    $cell = IOFactory::load($file->getPathname())->getActiveSheet()->getCell('I2');
    expect($cell->isFormula())->toBeFalse()->and($cell->getValue())->toBe($formula);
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

it('requires import.run company-wide', function () {
    $scoped = activeUser();
    assignRole($scoped, makeRole(['employees.view', 'import.run'], 'Site HR'), $this->p172);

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
