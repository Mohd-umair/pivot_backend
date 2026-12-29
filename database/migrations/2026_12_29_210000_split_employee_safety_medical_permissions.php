<?php

declare(strict_types=1);

use App\Services\Auth\PermissionReplacer;
use Illuminate\Database\Migrations\Migration;

/**
 * Step 2 of module > feature > action: Dashboard, Employees, Safety and
 * Medical. Each role keeps what it could do; what it held is kept in
 * role_permission_backups.
 *
 * One thing is new for a role that held an edit or export permission without
 * the matching view: the new actions bring the view with them.
 *
 * Deploy: backend and frontend together, then `php artisan permissions:sync`.
 */
return new class extends Migration
{
    private const string BATCH = 'employees-safety-medical';

    /**
     * hse.view showed the PPE of a worker on the profile only, so it becomes
     * safety.worker-ppe.view and never a permission that opens the PPE pages.
     *
     * @var array<string, list<string>>
     */
    private const array MAP = [
        'employees.view' => [
            'dashboard.overview.view',
            'employees.list.view',
            'employees.documents.view',
            'employees.contacts.view',
            'employees.transfers.view',
        ],
        'hr.edit' => [
            'employees.list.add', 'employees.list.edit', 'employees.list.delete',
            'employees.documents.add', 'employees.documents.edit', 'employees.documents.delete',
            'employees.contacts.add', 'employees.contacts.edit', 'employees.contacts.delete',
            'employees.transfers.add',
        ],
        'sensitive.view' => ['employees.documents.reveal'],
        'import.run' => ['employees.list.import'],
        'reports.export' => ['employees.list.export', 'safety.compliance.export'],
        'hse.view' => [
            'safety.inductions.view',
            'safety.certificates.view',
            'safety.violations.view',
            'safety.incidents.view',
            'safety.worker-ppe.view',
        ],
        'hse.edit' => [
            'safety.inductions.view',
            'safety.certificates.view',
            'safety.violations.view',
            'safety.incidents.view',
            'safety.worker-ppe.view',
            'safety.inductions.add', 'safety.inductions.edit', 'safety.inductions.delete',
            'safety.certificates.add', 'safety.certificates.edit', 'safety.certificates.delete',
            'safety.violations.add', 'safety.violations.edit', 'safety.violations.delete',
            'safety.incidents.add', 'safety.incidents.edit', 'safety.incidents.delete',
        ],
        'medical.view' => [
            'medical.screenings.view',
            'medical.diseases.view',
            'medical.register.view',
            'medical.summary.view',
        ],
        'medical.edit' => [
            'medical.screenings.add', 'medical.screenings.edit', 'medical.screenings.delete',
            'medical.diseases.add', 'medical.diseases.edit', 'medical.diseases.delete',
            'medical.register.edit',
        ],
        'medical.summary' => ['medical.summary.view'],
    ];

    /** @var array<string, string> */
    private const array MENU = [
        'employees.view' => 'employees.list.view',
        'hr.edit' => 'employees.list.edit',
        'sensitive.view' => 'employees.documents.reveal',
        'import.run' => 'employees.list.import',
        'reports.export' => 'employees.list.export',
        'hse.view' => 'safety.inductions.view',
        'hse.edit' => 'safety.inductions.edit',
        'medical.view' => 'medical.screenings.view',
        'medical.edit' => 'medical.screenings.edit',
        'medical.summary' => 'medical.summary.view',
    ];

    /**
     * The Dashboard link had no permission, although the page needs one.
     *
     * @var list<array{0: string, 1: string|null, 2: string}>
     */
    private const array LINKS = [
        ['/dashboard', null, 'dashboard.overview.view'],
        ['/certificates', 'hse.view', 'safety.certificates.view'],
        ['/incidents', 'hse.view', 'safety.incidents.view'],
    ];

    public function up(): void
    {
        app(PermissionReplacer::class)->replace(self::BATCH, self::MAP, self::MENU, self::LINKS);
    }

    public function down(): void
    {
        app(PermissionReplacer::class)->restore(self::BATCH, self::MAP, self::MENU, self::LINKS);
    }
};
