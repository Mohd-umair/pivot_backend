<?php

declare(strict_types=1);

use App\Enums\IdentityDocumentType;
use App\Models\Employee;
use App\Models\EmployeeIdentityDocument;
use App\Models\Induction;
use App\Models\PpeItem;
use App\Models\Project;
use App\Models\User;
use Carbon\CarbonImmutable;

/*
| Each part of the dashboard reaches only users with its permission, on the
| projects where they hold it. Today is 15-Dec-2026 in Dubai, window 30 days.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);

    $this->ravi = Employee::factory()->onProject($this->p1)->create(['full_name' => 'Ravi Kumar', 'joining_date' => '2026-12-01']);
    $this->amit = Employee::factory()->onProject($this->p1)->create(['full_name' => 'Amit Shah', 'joining_date' => '2026-12-10']);
    $this->tower = Employee::factory()->onProject($this->p2)->create(['full_name' => 'Tower Worker', 'joining_date' => '2026-12-12']);

    // Ravi: refresher overdue and passport expiring. Everyone still waits for a pre-employment screening.
    Induction::factory()->create(['employee_id' => $this->ravi->id, 'project_id' => $this->p1->id, 'conducted_on' => '2026-06-01', 'next_refresher_due' => '2026-12-01']);
    Induction::factory()->create(['employee_id' => $this->tower->id, 'project_id' => $this->p2->id, 'conducted_on' => '2026-06-02', 'next_refresher_due' => '2026-12-02']);
    foreach ([$this->ravi, $this->tower] as $worker) {
        EmployeeIdentityDocument::factory()->create(['employee_id' => $worker->id, 'doc_type' => IdentityDocumentType::Passport, 'expiry_date' => '2026-12-20']);
    }

    $shoes = PpeItem::query()->create(['name' => 'Dashboard shoes', 'unit' => 'PAIR', 'validity_days' => 180]);
    $vest = PpeItem::query()->create(['name' => 'Dashboard vest', 'unit' => 'NOS', 'validity_days' => 100]);
    $give = fn (Employee $e, string $on, PpeItem $item) => $this->actingAs(superAdmin())
        ->postJson("/api/v1/employees/{$e->public_id}/ppe-issues", [
            'issue_type' => 'new', 'issued_on' => $on, 'reason' => ppeReasonId(), 'give_anyway' => true,
            'items' => [['item' => $item->public_id, 'qty' => 1]],
        ])->assertCreated();
    $give($this->ravi, '2026-06-20', $shoes);  // 17-Dec-2026: due soon
    $give($this->amit, '2026-08-01', $vest);   // 09-Nov-2026: expired
    $give($this->tower, '2026-08-01', $vest);  // expired, P200
});

/** @return array{0: array<string, mixed>, 1: array<string, mixed>} [summary compliance, alerts] */
function dashboardOf(User $user, ?Project $project = null): array
{
    $query = $project === null ? '' : '?project='.$project->public_id;
    test()->actingAs($user);

    return [
        test()->getJson('/api/v1/dashboard/summary'.$query)->assertOk()->json('data.compliance'),
        test()->getJson('/api/v1/dashboard/alerts'.$query)->assertOk()->json('data'),
    ];
}

/** @param array<string, mixed> $values */
function filledKeys(array $values): array
{
    return array_keys(array_filter($values, static fn (mixed $v): bool => $v !== null));
}

it('gives the medical worklist, and no IDs or inductions, to someone with medical.screenings.view', function () {
    [$figures, $alerts] = dashboardOf(userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW, ...MEDICAL_EDIT, 'qr.tags.scan'], $this->p1));

    expect(filledKeys($figures))->toBe([])
        ->and(filledKeys($alerts))->toBe(['screening_pre_employment', 'screening_post_induction'])
        ->and($alerts['screening_pre_employment']['total'])->toBe(2)
        // Newest joiner first, like the worklist page.
        ->and(array_column(array_column($alerts['screening_pre_employment']['items'], 'employee'), 'full_name'))->toBe(['Amit Shah', 'Ravi Kumar'])
        ->and($alerts['screening_pre_employment']['items'][0]['date'])->toBe('2026-12-10')
        ->and($alerts['screening_post_induction']['total'])->toBe(1)
        ->and($alerts['screening_post_induction']['items'][0])->toMatchArray(['label' => null, 'date' => '2026-06-01'])
        ->and($alerts['screening_post_induction']['items'][0]['project']['code'])->toBe('P165');

    $rows = $this->getJson('/api/v1/dashboard/summary')->json('data.by_project');
    expect(array_column($rows, 'induction'))->toBe([null]);
});

it('gives expiring PPE only to someone with a PPE permission', function (string $permission) {
    [$figures, $alerts] = dashboardOf(userWith([...EMPLOYEES_VIEW, $permission], $this->p1));

    expect(filledKeys($figures))->toBe([])
        ->and(filledKeys($alerts))->toBe(['ppe_expired', 'ppe_due_soon'])
        ->and($alerts['ppe_expired']['total'])->toBe(1)
        ->and($alerts['ppe_expired']['items'][0])->toMatchArray(['label' => 'Dashboard vest', 'date' => '2026-11-09'])
        ->and($alerts['ppe_expired']['items'][0]['employee']['id'])->toBe($this->amit->public_id)
        ->and($alerts['ppe_due_soon']['total'])->toBe(1)
        ->and($alerts['ppe_due_soon']['items'][0]['label'])->toBe('Dashboard shoes');
})->with(['ppe.reports.view', 'ppe.reports.export']);

it('gives ID expiries to whoever sees ID numbers or edits the documents', function (string $permission) {
    [$figures, $alerts] = dashboardOf(userWith([...EMPLOYEES_VIEW, $permission], $this->p1));

    expect(filledKeys($figures))->toBe(['ids_expiring', 'ids_expired'])
        ->and($figures['ids_expiring'])->toBe(1)
        ->and(filledKeys($alerts))->toBe(['ids']);
})->with(['employees.documents.reveal', 'employees.documents.edit']);

it('gives nothing but headcounts to someone with employees.list.view only', function () {
    [$figures, $alerts] = dashboardOf(userWith(EMPLOYEES_VIEW, $this->p1));

    expect(filledKeys($figures))->toBe([])->and(filledKeys($alerts))->toBe([]);
});

it('counts each part only on the projects where the user holds its permission', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.documents.reveal'], $this->p1);
    assignRole($user, makeRole([...EMPLOYEES_VIEW, ...MEDICAL_VIEW, ...PPE_VIEW], 'Other site'), $this->p2);

    [$figures, $alerts] = dashboardOf($user);
    expect($figures['induction'])->toBe(['valid' => 0, 'due_soon' => 0, 'overdue' => 1, 'missing' => 1])
        ->and($figures['ids_expiring'])->toBe(1)
        ->and($alerts['refresher_overdue']['total'])->toBe(1)
        ->and($alerts['ids']['total'])->toBe(1)
        ->and($alerts['screening_pre_employment']['total'])->toBe(1)
        ->and($alerts['ppe_expired']['total'])->toBe(1)
        ->and($alerts['ppe_expired']['items'][0]['project']['code'])->toBe('P200');

    // With a project picked, only what the user may see there.
    [$figures, $alerts] = dashboardOf($user, $this->p2);
    expect(filledKeys($figures))->toBe([])
        ->and(filledKeys($alerts))->toBe(['screening_pre_employment', 'screening_post_induction', 'ppe_expired', 'ppe_due_soon']);
});

it('gives every part to a company-wide user with every permission', function () {
    [$figures, $alerts] = dashboardOf(superAdmin());

    expect($figures['ids_expiring'])->toBe(2)
        ->and($alerts)->not->toContain(null)
        ->and($alerts['screening_pre_employment']['total'])->toBe(3)
        ->and($alerts['ppe_expired']['total'])->toBe(2);
});
