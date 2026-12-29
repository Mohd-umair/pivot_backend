<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PpeIssue;
use App\Models\PpeItem;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->other = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $on = fn (string $no, string $type = 'LABOUR', ?Project $p = null, string $status = 'active') => Employee::factory()
        ->onProject($p ?? $this->project)->create(['employee_no' => $no, 'contract_type' => $type, 'status' => $status, 'joining_date' => '2026-01-01']);
    $this->a = $on('70001');
    $this->b = $on('70002');
    $this->staff = $on('70003', 'STAFF');
    $this->left = $on('70004', 'LABOUR', null, 'left');
    $this->foreign = $on('70005', 'LABOUR', $this->other);
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->project));
    $this->vest = PpeItem::query()->create(['name' => 'Bulk vest', 'unit' => 'NOS', 'validity_days' => 180]);
    $this->mask = PpeItem::query()->create(['name' => 'Bulk mask', 'unit' => 'NOS']);
});

function bulk(array $workers, array $items, array $extra = []): array
{
    return ['employees' => array_map(fn (Employee $e) => $e->public_id, $workers), 'issued_on' => '2026-12-15',
        'reason' => ppeReasonId(), 'items' => array_map(fn (PpeItem $i) => ['item' => $i->public_id, 'qty' => 1], $items), ...$extra];
}

it('lists only the workers the user may give PPE to, with filters', function () {
    $numbers = fn (string $query) => $this->getJson("/api/v1/ppe/workers{$query}")->assertOk()->json('data.*.employee_no');

    expect($numbers(''))->toBe(['70003', '70002', '70001']) // latest joiner first
        ->and($numbers('?contract_type=STAFF'))->toBe(['70003'])
        ->and($numbers('?employee_no=0002'))->toBe(['70002'])
        ->and($numbers('?name='.urlencode($this->a->full_name)))->toContain('70001')
        ->and($numbers("?project={$this->project->public_id}"))->toHaveCount(3)
        ->and($numbers("?project={$this->other->public_id}"))->toBe([]);

    $this->getJson('/api/v1/ppe/workers/ids?contract_type=LABOUR')->assertOk()
        ->assertJsonPath('data.total', 2)
        ->assertJsonPath('data.ids', [$this->b->public_id, $this->a->public_id]);
    $this->getJson('/api/v1/ppe/workers/filters')->assertOk()
        ->assertJsonCount(1, 'data.projects')
        ->assertJsonPath('data.projects.0.id', $this->project->public_id);
});

it('needs the right to give PPE', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_VIEW], $this->project));

    $this->getJson('/api/v1/ppe/workers')->assertForbidden();
    $this->getJson('/api/v1/ppe/workers/ids')->assertForbidden();
    $this->getJson('/api/v1/ppe/workers/filters')->assertForbidden();
    $this->postJson('/api/v1/ppe/workers/held', ['employees' => [$this->a->public_id]])->assertForbidden();
    $this->postJson('/api/v1/ppe/workers/sizes', ['employees' => [$this->a->public_id], 'item' => $this->vest->public_id])->assertForbidden();
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a], [$this->vest]))->assertForbidden();
});

it('gives the same items to every chosen worker', function () {
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->b], [$this->vest, $this->mask]))
        ->assertCreated()
        ->assertJsonPath('data.workers', 2)
        ->assertJsonPath('data.skipped', 0)
        ->assertJsonPath('data.not_given', [])
        ->assertJsonCount(4, 'data.given')
        ->assertJsonPath('data.given.*.employee.employee_no', ['70001', '70001', '70002', '70002'])
        ->assertJsonPath('data.given.*.item.name', ['Bulk vest', 'Bulk mask', 'Bulk vest', 'Bulk mask'])
        ->assertJsonPath('data.given.0.expires_on', '2027-06-13');

    foreach ([$this->a, $this->b] as $worker) {
        $issue = PpeIssue::query()->where('employee_id', $worker->id)->sole();
        expect($issue->items)->toHaveCount(2)->and($issue->project_id)->toBe($this->project->id);
    }
});

it('saves nothing when a chosen worker is not allowed', function (string $who) {
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->{$who}], [$this->vest]))
        ->assertUnprocessable()->assertJsonValidationErrors('employees');

    expect(PpeIssue::query()->count())->toBe(0);
})->with(['foreign', 'left']);

it('asks when some workers still hold a valid item, then skips or gives', function () {
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a], [$this->vest]))->assertCreated();

    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->b], [$this->vest]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['still_valid' => '1 worker still holds a valid item.'])
        ->assertJsonPath('still_valid.0.employee_no', '70001')
        ->assertJsonPath('still_valid.0.items.0', ['name' => 'Bulk vest', 'valid_until' => '2027-06-13']);
    expect(PpeIssue::query()->count())->toBe(1);

    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->b], [$this->vest], ['still_valid' => 'skip']))
        ->assertCreated()->assertJsonPath('data.workers', 1)->assertJsonPath('data.skipped', 1)
        ->assertJsonPath('data.given.*.employee.employee_no', ['70002'])
        ->assertJsonPath('data.not_given.*.employee_no', ['70001'])
        ->assertJsonPath('data.not_given.0.items.0.name', 'Bulk vest');
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->b], [$this->vest], ['still_valid' => 'skip']))
        ->assertUnprocessable()->assertJsonValidationErrors('still_valid');

    // Only the item still held is skipped; the mask is given.
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a], [$this->vest, $this->mask], ['still_valid' => 'skip']))->assertCreated();
    expect(PpeIssue::query()->where('employee_id', $this->a->id)->latest('id')->first()->items->pluck('ppe_item_id')->all())->toBe([$this->mask->id]);

    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->b], [$this->vest], ['still_valid' => 'give']))
        ->assertCreated()->assertJsonPath('data.workers', 2);
});

it('counts what the chosen workers hold', function () {
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a], [$this->vest]))->assertCreated();
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->b], [$this->vest], ['issued_on' => '2026-01-10']))->assertCreated();

    $this->postJson('/api/v1/ppe/workers/held', ['employees' => [$this->a->public_id, $this->b->public_id, $this->staff->public_id]])
        ->assertOk()
        ->assertJsonPath('data', [['item' => $this->vest->public_id, 'valid' => 1, 'due_soon' => 0, 'overdue' => 1]]);
});

it('checks the reason and the number of workers', function () {
    $this->postJson('/api/v1/ppe/bulk-issues', [...bulk([], [$this->vest]), 'reason' => ppeReasonId('Missing')])
        ->assertUnprocessable()->assertJsonValidationErrors(['employees' => 'Choose at least one worker.']);
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a], [$this->vest], ['reason' => ppeReasonId('Missing')]))
        ->assertUnprocessable()->assertJsonValidationErrors('deduction_amount');
});

it('gives each worker their own size, and offers it again next time', function () {
    $size = fn (string $s) => $this->vest->variants()->create(['size' => $s]);
    [$m, $l] = [$size('M'), $size('L')];
    $line = fn (array $workers) => ['items' => [['item' => $this->vest->public_id, 'variant' => $m->public_id, 'qty' => 1, 'workers' => $workers]]];
    $own = fn (Employee $e, $variant, int $qty = 1) => ['employee' => $e->public_id, 'variant' => $variant->public_id, 'size' => null, 'qty' => $qty];

    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->b], [], $line([$own($this->b, $l, 2)])))
        ->assertCreated()->assertJsonPath('data.workers', 2);

    $given = fn (Employee $e) => PpeIssue::query()->where('employee_id', $e->id)->sole()->items->map->only(['ppe_item_variant_id', 'size', 'qty'])->all();
    expect($given($this->a))->toBe([['ppe_item_variant_id' => $m->id, 'size' => 'M', 'qty' => 1]])
        ->and($given($this->b))->toBe([['ppe_item_variant_id' => $l->id, 'size' => 'L', 'qty' => 2]]);

    $this->postJson('/api/v1/ppe/workers/sizes', ['item' => $this->vest->public_id, 'employees' => [$this->staff->public_id, $this->b->public_id]])
        ->assertOk()
        ->assertJsonPath('data.0.employee_no', '70002')
        ->assertJsonPath('data.0.last', ['variant' => $l->public_id, 'label' => 'L', 'size' => 'L', 'issued_on' => '2026-12-15', 'status' => 'valid', 'days_left' => 180])
        ->assertJsonPath('data.1.last', null);
    $this->postJson('/api/v1/ppe/workers/sizes', ['item' => $this->vest->public_id, 'employees' => [$this->foreign->public_id]])
        ->assertUnprocessable()->assertJsonValidationErrors('employees');
});

it('says for each worker how long the last one is still valid', function (string $issuedOn, bool $expires, string $status, ?int $days) {
    $item = $expires ? $this->vest : $this->mask;
    $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a], [$item], ['issued_on' => $issuedOn]))->assertCreated();

    $this->postJson('/api/v1/ppe/workers/sizes', ['item' => $item->public_id, 'employees' => [$this->a->public_id]])
        ->assertOk()->assertJsonPath('data.0.last.status', $status)->assertJsonPath('data.0.last.days_left', $days);
})->with([
    'due soon' => ['2026-06-30', true, 'due_soon', 12],
    'expires today' => ['2026-06-18', true, 'due_soon', 0],
    'expired' => ['2026-06-13', true, 'overdue', -5],
    'never expires' => ['2026-01-10', false, 'valid', null],
]);

it('refuses a wrong size, quantity or worker in the size list', function () {
    $size = $this->vest->variants()->create(['size' => 'M']);
    $foreign = $this->mask->variants()->create(['size' => 'M']);
    $good = ['employee' => $this->a->public_id, 'variant' => $size->public_id, 'size' => null, 'qty' => 1];
    $bad = [
        [[...$good, 'variant' => $foreign->public_id]],
        [[...$good, 'qty' => 0]],
        [[...$good, 'employee' => $this->b->public_id]], // not chosen
        [$good, $good],
        ['x'],
    ];

    foreach ($bad as $workers) {
        $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a], [], ['items' => [['item' => $this->vest->public_id, 'qty' => 1, 'workers' => $workers]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.workers');
    }
    expect(PpeIssue::query()->count())->toBe(0);
});

it('exports what was just given, only what the user may see', function () {
    $ids = $this->postJson('/api/v1/ppe/bulk-issues', bulk([$this->a, $this->b], [$this->vest]))
        ->assertCreated()->json('data.given.*.issue_id');

    $file = $this->postJson('/api/v1/ppe/bulk-issues.xlsx', ['issues' => $ids])->assertOk()
        ->assertDownload('ppe-issued-2026-12-15.xlsx')->baseResponse->getFile();
    $rows = IOFactory::load($file->getPathname())->getActiveSheet()->toArray();
    expect(array_column(array_slice($rows, 6), 2))->toEqual(['70001', '70002'])
        ->and($rows[6][6])->toBe('Bulk vest')
        ->and(SensitiveAccessLog::query()->latest('id')->first()->context['export'])->toBe('ppe_issued');

    $this->postJson('/api/v1/ppe/bulk-issues.xlsx', ['issues' => []])->assertUnprocessable();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->other));
    $this->postJson('/api/v1/ppe/bulk-issues.xlsx', ['issues' => $ids])->assertNotFound();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, 'ppe.given.add'], $this->project));
    $this->postJson('/api/v1/ppe/bulk-issues.xlsx', ['issues' => $ids])->assertForbidden(); // needs ppe.given.export
});
