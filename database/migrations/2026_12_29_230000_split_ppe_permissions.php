<?php

declare(strict_types=1);

use App\Services\Auth\PermissionReplacer;
use Illuminate\Database\Migrations\Migration;

/**
 * Step 3 of module > feature > action: PPE. Each role keeps what it could do;
 * what it held is kept in role_permission_backups.
 *
 * safety.worker-ppe.view is not touched: it shows PPE on the profile only and
 * never opens a PPE page.
 *
 * Deploy: backend and frontend together, then `php artisan permissions:sync`.
 */
return new class extends Migration
{
    private const string BATCH = 'ppe';

    /** What ppe.view opened. ppe.issue and ppe.allot included it. */
    private const array READ = [
        'ppe.given.view', 'ppe.given.export',
        'ppe.reports.view', 'ppe.reports.export',
        'ppe.subcontractors.view',
        'ppe.stock.view',
    ];

    /** @var array<string, list<string>> */
    private const array MAP = [
        'ppe.view' => self::READ,
        'ppe.issue' => [
            ...self::READ,
            'ppe.given.add', 'ppe.given.edit', 'ppe.given.delete', 'ppe.given.import',
            'ppe.subcontractors.add', 'ppe.subcontractors.edit', 'ppe.subcontractors.delete',
        ],
        'ppe.allot' => [
            ...self::READ,
            'ppe.stock.add', 'ppe.stock.edit', 'ppe.stock.delete',
        ],
        'ppe.settings' => [
            'ppe.items.view', 'ppe.items.add', 'ppe.items.edit', 'ppe.items.delete', 'ppe.items.import',
            'ppe.reasons.view', 'ppe.reasons.add', 'ppe.reasons.edit', 'ppe.reasons.delete',
            'ppe.kits.view', 'ppe.kits.add', 'ppe.kits.edit', 'ppe.kits.delete',
        ],
    ];

    /** @var array<string, string> */
    private const array MENU = [
        'ppe.view' => 'ppe.given.view',
        'ppe.issue' => 'ppe.given.add',
        'ppe.allot' => 'ppe.stock.add',
        'ppe.settings' => 'ppe.items.view',
    ];

    /**
     * Each page has its own permission now.
     *
     * @var list<array{0: string, 1: string|null, 2: string}>
     */
    private const array LINKS = [
        ['/ppe/expiring', 'ppe.view', 'ppe.reports.view'],
        ['/ppe/monthly', 'ppe.view', 'ppe.reports.view'],
        ['/ppe/subcontractors', 'ppe.view', 'ppe.subcontractors.view'],
        ['/ppe/allotments', 'ppe.view', 'ppe.stock.view'],
        ['/ppe/reasons', 'ppe.settings', 'ppe.reasons.view'],
        ['/ppe/kits', 'ppe.settings', 'ppe.kits.view'],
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
