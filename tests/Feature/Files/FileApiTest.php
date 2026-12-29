<?php

declare(strict_types=1);

use App\Enums\FileCategory;
use App\Enums\SensitiveAction;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeIdentityDocument;
use App\Models\HealthRegister;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['induction.files.disk' => 'local', 'induction.files.max_upload_kb' => 5120]);

    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);
    $this->worker = Employee::factory()->onProject($this->p1)->create();
    $this->passport = EmployeeIdentityDocument::factory()->create(['employee_id' => $this->worker->id]);
    $this->otherDocument = EmployeeIdentityDocument::factory()->emiratesId()->create(['employee_id' => $this->worker->id]);

    $this->hr = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT, 'employees.documents.reveal', 'employees.list.import'], $this->p1);
    $this->hseAdmin = userWith([...EMPLOYEES_VIEW, 'employees.documents.reveal', ...SAFETY_EDIT, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan'], $this->p1);
    $this->nurse = userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW, ...MEDICAL_EDIT, 'qr.tags.scan'], $this->p1);
    $this->viewer = userWith([...EMPLOYEES_VIEW, 'qr.tags.scan'], $this->p1);
});

function pdfUpload(string $name = 'passport scan.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
}

function imageUpload(string $name = 'passport scan.png'): UploadedFile
{
    return UploadedFile::fake()->image($name, 400, 250);
}

/* ---------- upload ---------- */

it('uploads an ID copy to the private disk and attaches it', function () {
    $response = $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => pdfUpload('../../etc/identity copy.pdf'),
        'category' => 'identity_document',
        'employee' => $this->worker->public_id,
        'record' => $this->otherDocument->public_id,
    ], ['Accept' => 'application/json'])->assertCreated()
        ->assertJsonPath('data.mime', 'application/pdf')
        ->assertJsonPath('data.name', 'identity copy.pdf')
        ->assertJsonPath('data.category', 'identity_document')
        ->assertJsonMissingPath('data.path')
        ->assertJsonMissingPath('data.disk');

    $file = StoredFile::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    expect($this->otherDocument->fresh()->file_id)->toBe($file->id)
        ->and($file->path)->toStartWith('identity_document/')
        ->and($file->sha256)->toHaveLength(64);
    Storage::disk('local')->assertExists($file->path);

    $this->actingAs($this->hr)->getJson("/api/v1/employees/{$this->worker->public_id}/documents")
        ->assertOk()->assertJsonPath('data.0.file.id', $file->public_id)->assertJsonPath('data.0.has_file', true);
});

it('keeps the passport front when its back is replaced, and has no sides for photos', function () {
    $send = fn (string $side) => $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => UploadedFile::fake()->image("passport-{$side}.jpg"),
        'category' => 'identity_document',
        'employee' => $this->worker->public_id,
        'record' => $this->passport->public_id,
        'side' => $side,
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    $front = $send('front');
    $send('back');
    $back = $send('back'); // replace the back

    $passport = $this->passport->fresh();
    expect($passport->file_id)->toBe(StoredFile::query()->where('public_id', $front)->value('id'))
        ->and($passport->back_file_id)->toBe(StoredFile::query()->where('public_id', $back)->value('id'));

    // Both passport images are mandatory: a side can be replaced, never removed.
    $this->actingAs($this->hr)->deleteJson("/api/v1/files/{$back}")
        ->assertUnprocessable()->assertJsonPath('message', 'Passport front and back images are required. Upload a new image to replace this one instead.');
    $this->actingAs($this->hr)->deleteJson("/api/v1/files/{$front}")->assertUnprocessable();
    $passport = $this->passport->fresh();
    expect($passport->back_file_id)->not->toBeNull()->and($passport->file_id)->not->toBeNull();

    $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => UploadedFile::fake()->image('me.jpg'), 'category' => 'photo', 'employee' => $this->worker->public_id, 'side' => 'back',
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['side']);
});

it('accepts only PDF, JPG and PNG up to 5 MB, judged by content', function () {
    $base = ['category' => 'identity_document', 'employee' => $this->worker->public_id, 'record' => $this->otherDocument->public_id];

    $this->actingAs($this->hr)->post('/api/v1/files', [...$base, 'file' => UploadedFile::fake()->createWithContent('evil.pdf', '<?php echo 1;')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $this->actingAs($this->hr)->post('/api/v1/files', [...$base, 'file' => UploadedFile::fake()->create('big.pdf', 6000, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);
    $this->actingAs($this->hr)->post('/api/v1/files', [...$base, 'record' => null, 'file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['record']);

    expect(StoredFile::query()->count())->toBe(0);
});

it('stores passport front and back images in separate slots and rejects passport PDFs', function () {
    $base = [
        'category' => 'identity_document',
        'employee' => $this->worker->public_id,
        'record' => $this->passport->public_id,
    ];

    $front = $this->actingAs($this->hr)->post('/api/v1/files', [...$base, 'file' => imageUpload('passport-front.png')], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');
    $back = $this->actingAs($this->hr)->post('/api/v1/files', [...$base, 'side' => 'back', 'file' => imageUpload('passport-back.png')], ['Accept' => 'application/json'])
        ->assertCreated()->json('data.id');

    expect($this->passport->fresh()->file_id)->toBe(StoredFile::query()->where('public_id', $front)->value('id'))
        ->and($this->passport->fresh()->back_file_id)->toBe(StoredFile::query()->where('public_id', $back)->value('id'));

    $this->actingAs($this->hr)->getJson("/api/v1/employees/{$this->worker->public_id}/documents")
        ->assertOk()->assertJsonPath('data.1.file.id', $front)->assertJsonPath('data.1.back_file.id', $back);
    $this->actingAs($this->hr)->get("/api/v1/files/{$back}")->assertOk();
    $this->actingAs($this->hr)->getJson("/api/v1/employees/{$this->worker->public_id}/documents")
        ->assertJsonPath('data.1.has_front_file', true)->assertJsonPath('data.1.has_back_file', true);

    $this->actingAs($this->hr)->post('/api/v1/files', [...$base, 'file' => pdfUpload()], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);

    $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => imageUpload('id-back.png'),
        'category' => 'identity_document',
        'employee' => $this->worker->public_id,
        'record' => $this->otherDocument->public_id,
        'side' => 'back',
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['side']);
});

it('needs the edit right of the part the file belongs to', function () {
    $certificate = EmployeeCertificate::factory()->create(['employee_id' => $this->worker->id]);
    $certUpload = fn () => ['file' => pdfUpload('rigger.pdf'), 'category' => 'certificate', 'employee' => $this->worker->public_id, 'record' => $certificate->public_id];

    $this->actingAs($this->hr)->post('/api/v1/files', $certUpload(), ['Accept' => 'application/json'])->assertForbidden();
    $this->actingAs($this->hseAdmin)->post('/api/v1/files', $certUpload(), ['Accept' => 'application/json'])->assertCreated();
    $this->actingAs($this->hseAdmin)->post('/api/v1/files', [
        'file' => pdfUpload(), 'category' => 'identity_document', 'employee' => $this->worker->public_id, 'record' => $this->passport->public_id,
    ], ['Accept' => 'application/json'])->assertForbidden();

    // An employee outside the user's projects does not exist for them.
    $elsewhere = Employee::factory()->onProject($this->p2)->create();
    $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => UploadedFile::fake()->image('me.jpg'), 'category' => 'photo', 'employee' => $elsewhere->public_id,
    ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['employee']);
});

it('attaches the health register copy for the nurse once the register is open', function () {
    $payload = fn () => ['file' => pdfUpload('register.pdf'), 'category' => 'health_register', 'employee' => $this->worker->public_id];

    $this->actingAs($this->nurse)->post('/api/v1/files', $payload(), ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['record']);

    HealthRegister::query()->create(['employee_id' => $this->worker->id, 'opened_on' => '2026-01-01']);
    $this->actingAs($this->hseAdmin)->post('/api/v1/files', $payload(), ['Accept' => 'application/json'])->assertForbidden();
    $id = $this->actingAs($this->nurse)->post('/api/v1/files', $payload(), ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    $this->actingAs($this->nurse)->getJson("/api/v1/employees/{$this->worker->public_id}/health-register")
        ->assertOk()->assertJsonPath('data.file.id', $id);
});

it('re-encodes photos as small JPEGs and shows them inline on the profile', function () {
    $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => UploadedFile::fake()->image('selfie.png', 2400, 1600),
        'category' => 'photo',
        'employee' => $this->worker->public_id,
    ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.mime', 'image/jpeg')->assertJsonPath('data.name', 'selfie.jpg');

    $file = $this->worker->fresh()->photo;
    [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($file->path));
    expect([$width, $height])->toBe([800, 533]);

    $this->actingAs($this->viewer)->getJson("/api/v1/employees/{$this->worker->public_id}")
        ->assertOk()->assertJsonPath('data.photo', fn (string $uri) => str_starts_with($uri, 'data:image/jpeg;base64,'));

    // PDFs are not photos.
    $this->actingAs($this->hr)->post('/api/v1/files', ['file' => pdfUpload(), 'category' => 'photo', 'employee' => $this->worker->public_id], ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors(['file']);
});

it('replaces an attachment and keeps the old file for audit', function () {
    $send = fn () => $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => pdfUpload(), 'category' => 'identity_document', 'employee' => $this->worker->public_id, 'record' => $this->otherDocument->public_id,
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

    $first = $send();
    $second = $send();

    expect(StoredFile::query()->where('public_id', $first)->exists())->toBeFalse()
        ->and(StoredFile::withTrashed()->where('public_id', $first)->exists())->toBeTrue()
        ->and($this->otherDocument->fresh()->file_id)->toBe(StoredFile::query()->where('public_id', $second)->value('id'));
    $this->actingAs($this->hr)->get("/api/v1/files/{$first}")->assertNotFound();
});

/* ---------- download ---------- */

it('logs every download', function () {
    $id = $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => pdfUpload(), 'category' => 'identity_document', 'employee' => $this->worker->public_id, 'record' => $this->otherDocument->public_id,
    ], ['Accept' => 'application/json'])->json('data.id');

    $inline = $this->actingAs($this->hr)->get("/api/v1/files/{$id}")->assertOk();
    expect($inline->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($inline->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($inline->headers->get('Cache-Control'))->toContain('no-store')
        ->and($inline->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($inline->streamedContent())->toStartWith('%PDF');

    $this->actingAs($this->hseAdmin)->get("/api/v1/files/{$id}?download=1")
        ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="passport scan.pdf"');

    $logs = SensitiveAccessLog::query()->where('action', SensitiveAction::DownloadFile)->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('user_id')->all())->toBe([$this->hr->id, $this->hseAdmin->id])
        ->and($logs[0]->employee_id)->toBe($this->worker->id)
        ->and($logs[0]->context)->toMatchArray(['file' => $id, 'category' => 'identity_document', 'disposition' => 'inline'])
        ->and($logs[1]->context['disposition'])->toBe('attachment');
});

it('checks the right of the record the file hangs on', function () {
    $passportCopy = StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'category' => FileCategory::IdentityDocument, 'disk' => 'local', 'path' => 'identity_document/a.pdf']);
    Storage::disk('local')->put('identity_document/a.pdf', '%PDF-1.4');
    $this->passport->forceFill(['file_id' => $passportCopy->id])->save();

    $register = StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'category' => FileCategory::HealthRegister, 'disk' => 'local', 'path' => 'health_register/b.pdf']);
    Storage::disk('local')->put('health_register/b.pdf', '%PDF-1.4');
    HealthRegister::query()->create(['employee_id' => $this->worker->id, 'opened_on' => '2026-01-01', 'file_id' => $register->id]);

    // ID copies need employees.documents.reveal; health registers need medical.register.view.
    $this->actingAs($this->viewer)->get("/api/v1/files/{$passportCopy->public_id}")->assertForbidden();
    $this->actingAs($this->hseAdmin)->get("/api/v1/files/{$register->public_id}")->assertForbidden();
    $this->actingAs($this->nurse)->get("/api/v1/files/{$register->public_id}")->assertOk();

    // Outside the user's projects, unattached files and imports: not found.
    $other = userWith([...EMPLOYEES_VIEW, 'employees.documents.reveal', ...MEDICAL_VIEW], $this->p2);
    $this->actingAs($other)->get("/api/v1/files/{$passportCopy->public_id}")->assertNotFound();
    $orphan = StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'category' => FileCategory::Certificate]);
    $import = StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'category' => FileCategory::Import]);
    $this->actingAs($this->hr)->get("/api/v1/files/{$orphan->public_id}")->assertNotFound();
    $this->actingAs($this->hr)->get("/api/v1/files/{$import->public_id}")->assertNotFound();

    expect(SensitiveAccessLog::query()->where('action', SensitiveAction::DownloadFile)->count())->toBe(1);
});

it('removes an attachment with the edit right only', function () {
    $id = $this->actingAs($this->hr)->post('/api/v1/files', [
        'file' => pdfUpload(), 'category' => 'identity_document', 'employee' => $this->worker->public_id, 'record' => $this->otherDocument->public_id,
    ], ['Accept' => 'application/json'])->json('data.id');

    $this->actingAs($this->hseAdmin)->deleteJson("/api/v1/files/{$id}")->assertForbidden();
    $this->actingAs($this->hr)->deleteJson("/api/v1/files/{$id}")->assertNoContent();

    expect($this->otherDocument->fresh()->file_id)->toBeNull()
        ->and(StoredFile::withTrashed()->where('public_id', $id)->first()?->trashed())->toBeTrue();
});

it('requires sign-in for files', function () {
    $file = StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'category' => FileCategory::Certificate]);

    $this->getJson("/api/v1/files/{$file->public_id}")->assertUnauthorized();
    $this->postJson('/api/v1/files', [])->assertUnauthorized();
});
