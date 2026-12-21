<?php

declare(strict_types=1);

use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * A small sheet shaped like the ERP "PPE Item codes" file: a title row,
 * headers on row 2, one bad unit and one repeated code.
 *
 * @param  list<list<string>>  $rows
 */
function ppeWorkbook(array $rows): UploadedFile
{
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle('PPE Items');
    $ws->setCellValue('A1', 'PIVOT PPE ITEM CODES');
    $ws->fromArray(['Item Code', 'Description', 'Type', 'Unit'], null, 'A2');
    foreach ($rows as $r => $cells) {
        foreach ($cells as $c => $value) {
            // Text cells, as in the ERP export (codes keep their leading 0).
            $ws->setCellValueExplicit([$c + 1, $r + 3], $value, DataType::TYPE_STRING);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'ppe').'.xlsx';
    (new Xlsx($book))->save($path);

    return new UploadedFile($path, 'PPE Item codes.xlsx', null, null, true);
}

beforeEach(function () {
    Storage::fake('local');
    $this->admin = userWith(['ppe.settings']);
    $this->file = ppeWorkbook([
        ['010622010079', 'SAFETY SHOE FOR LABOUR - SIZE 42', 'Inventory', 'PAIR'],
        ['010622010080', 'SAFETY SHOE FOR LABOUR - SIZE 43', 'Inventory', 'PAIR'],
        ['010622010053', 'SAFETY VEST FOR STAFF', 'Inventory', 'NOS'],
        ['010622010070', 'DISPOSABLE PLASTIC APRON', 'Inventory', 'KG'],
        ['010622010079', 'SAFETY SHOE FOR LABOUR - SIZE 42', 'Inventory', 'PAIR'],
    ]);
});

it('needs ppe.settings company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);

    $this->actingAs(userWith(['ppe.settings'], $project))
        ->post('/api/v1/ppe/imports', ['file' => $this->file], ['Accept' => 'application/json'])
        ->assertForbidden();
});

it('suggests the header row and the mapping after upload', function () {
    $this->actingAs($this->admin)
        ->post('/api/v1/ppe/imports', ['file' => $this->file], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.status', 'uploaded')
        ->assertJsonPath('data.summary.sheet', 'PPE Items')
        ->assertJsonPath('data.summary.header_row', 2)
        ->assertJsonPath('data.summary.mapping.erp_item_code', 0)
        ->assertJsonPath('data.summary.mapping.item', 1)
        ->assertJsonPath('data.summary.mapping.unit', 3)
        ->assertJsonPath('data.summary.mapping.size', null);
});

it('previews without saving, then imports on confirm', function () {
    $id = $this->actingAs($this->admin)
        ->post('/api/v1/ppe/imports', ['file' => $this->file], ['Accept' => 'application/json'])
        ->json('data.id');

    $this->postJson("/api/v1/ppe/imports/{$id}/analyse", [
        'sheet' => 'PPE Items',
        'header_row' => 2,
        'mapping' => ['item' => 1, 'erp_item_code' => 0, 'unit' => 3, 'validity_days' => null, 'colour' => null, 'size' => null, 'category' => null],
        'parse_description' => true,
    ])
        ->assertOk()
        ->assertJsonPath('data.status', 'previewed')
        ->assertJsonPath('data.summary.counts.new_items', 2)
        ->assertJsonPath('data.summary.counts.new_variants', 3)
        ->assertJsonPath('data.summary.preview.0.item', 'Safety shoe')
        ->assertJsonPath('data.summary.preview.0.size', '42')
        ->assertJsonPath('data.summary.preview.0.category', 'labour')
        ->assertJsonPath('data.summary.errors.0.row', 6)
        ->assertJsonPath('data.summary.errors.1.row', 7);

    expect(PpeItem::query()->count())->toBe(0); // the preview saved nothing

    $this->postJson("/api/v1/ppe/imports/{$id}/confirm")
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    $shoe = PpeItem::query()->where('name', 'Safety shoe')->sole();
    expect($shoe->unit)->toBe('PAIR')
        ->and($shoe->variants()->pluck('size')->sort()->values()->all())->toBe(['42', '43'])
        ->and(PpeItemVariant::query()->where('erp_item_code', '010622010053')->sole()->category?->value)->toBe('staff');
});

it('updates the variant that already has the ERP code instead of adding one', function () {
    $item = PpeItem::query()->create(['name' => 'Safety shoes', 'unit' => 'PAIR']);
    $item->variants()->create(['size' => '42', 'category' => 'labour', 'erp_item_code' => '010622010079']);

    $id = $this->actingAs($this->admin)
        ->post('/api/v1/ppe/imports', ['file' => $this->file], ['Accept' => 'application/json'])
        ->json('data.id');
    $this->postJson("/api/v1/ppe/imports/{$id}/analyse", ['sheet' => 'PPE Items', 'header_row' => 2, 'parse_description' => true])
        ->assertOk();
    $this->postJson("/api/v1/ppe/imports/{$id}/confirm")->assertOk();

    expect(PpeItemVariant::query()->where('erp_item_code', '010622010079')->count())->toBe(1)
        ->and(PpeItemVariant::query()->where('erp_item_code', '010622010079')->sole()->ppe_item_id)->toBe($item->id);
});

it('cannot confirm before a preview, nor twice', function () {
    $id = $this->actingAs($this->admin)
        ->post('/api/v1/ppe/imports', ['file' => $this->file], ['Accept' => 'application/json'])
        ->json('data.id');

    $this->postJson("/api/v1/ppe/imports/{$id}/confirm")->assertUnprocessable();

    $this->postJson("/api/v1/ppe/imports/{$id}/analyse", ['sheet' => 'PPE Items', 'header_row' => 2])->assertOk();
    $this->postJson("/api/v1/ppe/imports/{$id}/confirm")->assertOk();
    $this->postJson("/api/v1/ppe/imports/{$id}/confirm")->assertUnprocessable();
});

