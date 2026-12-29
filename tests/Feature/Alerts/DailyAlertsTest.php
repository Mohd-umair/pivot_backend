<?php

declare(strict_types=1);

use App\Enums\AlertEvent;
use App\Enums\EmployeeStatus;
use App\Enums\IdentityDocumentType;
use App\Mail\ComplianceDigestMail;
use App\Models\AlertRule;
use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeIdentityDocument;
use App\Models\Induction;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\Alerts\AlertDigest;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Mail;

/*
| Today is 15-Dec-2026 in Dubai. A site role is held on P172C only, a head
| office role company-wide; the rules decide which events each role gets.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 06:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    Mail::fake();

    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C', 'name' => 'Airport']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200', 'name' => 'Tower']);

    $worker = function (Project $p, string $no, ?string $due, array $attributes = []): Employee {
        $e = Employee::factory()->onProject($p)->create(['employee_no' => $no, ...$attributes]);
        if ($due !== null) {
            Induction::factory()->create(['employee_id' => $e->id, 'project_id' => $p->id, 'next_refresher_due' => $due]);
        }

        return $e;
    };
    $this->dueSoon = $worker($this->p1, 'E001', '2026-12-25', ['full_name' => 'Ravi Kumar']);
    $this->dueLater = $worker($this->p1, 'E002', '2027-01-30'); // 46 days: outside a 30-day rule
    $this->overdue = $worker($this->p2, 'E100', '2026-12-01');
    $this->leaver = $worker($this->p1, 'E003', '2026-12-20', ['status' => EmployeeStatus::Left]);

    $rigger = CertificateType::query()->where('name', 'Rigger')->firstOrFail();
    EmployeeCertificate::factory()->create(['employee_id' => $this->dueSoon->id, 'certificate_type_id' => $rigger->id, 'expires_on' => '2026-12-10']);
    EmployeeIdentityDocument::factory()->create(['employee_id' => $this->overdue->id, 'doc_type' => IdentityDocumentType::Passport, 'expiry_date' => '2027-01-05']);

    $this->siteRole = makeRole([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.documents.reveal'], 'Site HSE');
    $this->officeRole = makeRole([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.documents.reveal'], 'Head office');
    $this->otherRole = makeRole([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.documents.reveal'], 'Unrelated');

    $this->site = activeUser(['email' => 'site@example.test', 'name' => 'Site Admin']);
    assignRole($this->site, $this->siteRole, $this->p1);
    $this->office = activeUser(['email' => 'office@example.test', 'name' => 'Office Manager']);
    assignRole($this->office, $this->officeRole);
    $this->bystander = activeUser(['email' => 'other@example.test']);
    assignRole($this->bystander, $this->otherRole, $this->p1);

    $rule = fn (AlertEvent $event, array $roles, int $days = 30) => AlertRule::query()->create([
        'company_id' => pivotCompany()->id,
        'event' => $event,
        'days_before' => $days,
        'channel' => 'mail',
        'recipient_role_ids' => array_map(fn (Role $r) => $r->id, $roles),
    ]);
    $rule(AlertEvent::RefresherDue, [$this->siteRole, $this->officeRole]);
    $rule(AlertEvent::RefresherOverdue, [$this->siteRole, $this->officeRole], 0);
    $rule(AlertEvent::CertificateExpiry, [$this->officeRole]);
    $rule(AlertEvent::IdExpiry, [$this->siteRole, $this->officeRole]);
});

/** @return list<AlertDigest> digests queued to $user */
function digestsFor(User $user): array
{
    return Mail::queued(ComplianceDigestMail::class, fn (ComplianceDigestMail $m) => $m->hasTo($user->email))
        ->map(fn (ComplianceDigestMail $m) => $m->digest)->values()->all();
}

it('queues one project digest to site roles and one all-projects digest to company-wide roles', function () {
    $this->artisan('alerts:daily')->assertSuccessful();

    $site = digestsFor($this->site);
    expect($site)->toHaveCount(1)
        ->and($site[0]->scope)->toBe('P172C · Airport')
        ->and($site[0]->allProjects)->toBeFalse()
        // Only P172C; the certificate rule is not addressed to the site role.
        ->and($site[0]->counts())->toBe(['refresher_due' => 1]);

    $office = digestsFor($this->office);
    expect($office)->toHaveCount(1)
        ->and($office[0]->scope)->toBe('All projects')
        ->and($office[0]->counts())->toBe([
            'refresher_due' => 1,
            'refresher_overdue' => 1,
            'certificate_expiry' => 1,
            'id_expiry' => 1,
        ]);

    expect(digestsFor($this->bystander))->toBe([]);
    Mail::assertQueuedCount(2);
});

it('lists the right rows: days ahead, overdue, expired certificates, active employees only', function () {
    $this->artisan('alerts:daily')->assertSuccessful();

    $sections = collect(digestsFor($this->office)[0]->sections)->keyBy('event');
    $due = $sections['refresher_due']['items'];

    expect(array_column($due, 'employee_no'))->toBe(['E001']) // not the leaver, not day 46
        ->and($due[0]['due_on'])->toBe('2026-12-25')
        ->and($due[0]['status'])->toBe('Due soon')
        ->and($due[0]['project'])->toBe('P172C')
        ->and($due[0]['url'])->toEndWith('/employees/'.$this->dueSoon->public_id)
        ->and($sections['refresher_overdue']['items'][0]['status'])->toBe('Overdue')
        ->and($sections['certificate_expiry']['items'][0]['label'])->toBe('Rigger')
        ->and($sections['certificate_expiry']['items'][0]['status'])->toBe('Expired')
        ->and($sections['id_expiry']['items'][0]['label'])->toBe('Passport');
});

it('follows days_before, the active flag and the role list from the rules', function () {
    AlertRule::query()->where('event', AlertEvent::RefresherDue)->update(['days_before' => 60]);
    AlertRule::query()->where('event', AlertEvent::IdExpiry)->update(['is_active' => false]);
    AlertRule::query()->where('event', AlertEvent::RefresherOverdue)->sole()->update(['recipient_role_ids' => [$this->otherRole->id]]);

    $this->artisan('alerts:daily')->assertSuccessful();

    expect(digestsFor($this->office)[0]->counts())->toBe(['refresher_due' => 2, 'certificate_expiry' => 1])
        // The overdue worker is on P200, where the bystander's role is not held.
        ->and(digestsFor($this->bystander))->toBe([]);
});

it('skips inactive users, expired assignments and empty digests', function () {
    $this->site->forceFill(['is_active' => false])->save();
    $late = activeUser(['email' => 'late@example.test']);
    assignRole($late, $this->siteRole, $this->p1, '2027-01-01');
    $empty = activeUser(['email' => 'empty@example.test']);
    assignRole($empty, $this->siteRole, Project::factory()->create(['company_id' => pivotCompany()->id]));

    $this->artisan('alerts:daily')->assertSuccessful();

    expect(digestsFor($this->site))->toBe([])
        ->and(digestsFor($late))->toBe([])
        ->and(digestsFor($empty))->toBe([]);
});

it('sends nothing on a dry run', function () {
    $this->artisan('alerts:daily --dry-run')
        ->expectsOutputToContain('Would send 2 digest(s)')
        ->assertSuccessful();

    Mail::assertNothingQueued();
});

it('renders the digest as Markdown mail without letting names inject markup', function () {
    $this->dueSoon->forceFill(['full_name' => 'Evil [click](http://bad.example) <b>x</b> | y'])->save();

    $this->artisan('alerts:daily')->assertSuccessful();
    $html = (new ComplianceDigestMail(digestsFor($this->office)[0]))->render();

    expect($html)->toContain('Compliance alerts, 15-Dec-2026')
        ->toContain('Induction refresher due')
        ->toContain('25-Dec-2026')
        ->toContain($this->dueSoon->public_id)
        ->not->toContain('href="http://bad.example"')
        ->not->toContain('<b>x</b>');
});

it('is scheduled daily at 07:00 Dubai time', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'alerts:daily'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 7 * * *')
        ->and($event->timezone)->toBe('Asia/Dubai');
});
