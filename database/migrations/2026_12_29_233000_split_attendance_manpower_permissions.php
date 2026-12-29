<?php

declare(strict_types=1);

use App\Services\Auth\PermissionReplacer;
use Illuminate\Database\Migrations\Migration;

/**
 * Step 4 of module > feature > action: Attendance and Manpower, with the
 * transfer requests. Each role keeps what it could do; what it held is kept in
 * role_permission_backups.
 *
 * Deploy: backend and frontend together, then `php artisan permissions:sync`.
 */
return new class extends Migration
{
    private const string BATCH = 'attendance-manpower';

    /** What manpower.view opened. All but the foreman's and the engineer's permission included it. */
    private const array READ = [
        'attendance.daily.view',
        'manpower.report.view', 'manpower.report.export',
        'manpower.absent.view',
        'manpower.timesheets.view',
        'manpower.month.view', 'manpower.month.export',
    ];

    /** @var array<string, list<string>> */
    private const array MAP = [
        'manpower.view' => [...self::READ],
        'manpower.manage' => [...self::READ, 'manpower.zones.view', 'manpower.zones.add', 'manpower.zones.edit', 'manpower.zones.delete', 'manpower.supplier-workers.view', 'manpower.supplier-workers.add', 'manpower.supplier-workers.edit', 'manpower.supplier-workers.delete', 'manpower.supplier-workers.import'],
        'manpower.approve' => ['manpower.approvals.view', 'manpower.approvals.approve'],
        'manpower.correct' => [...self::READ, 'manpower.issues.view', 'manpower.issues.add', 'manpower.issues.delete', 'manpower.timesheets.import', 'manpower.timesheets.settle'],
        'manpower.absent' => [...self::READ, 'manpower.absent.confirm'],
        'manpower.month' => [...self::READ, 'manpower.month.confirm', 'manpower.month.reopen'],
        'manpower.team' => ['manpower.team.view', 'manpower.team.edit', 'manpower.team.send'],
        'attendance.view' => ['attendance.other-site.view', 'attendance.other-site.export'],
        'attendance.devices' => ['attendance.other-site.view', 'attendance.other-site.export', 'attendance.devices.view', 'attendance.devices.edit', 'attendance.devices.sync'],
        'transfers.approve' => ['attendance.transfer-requests.view', 'attendance.transfer-requests.approve'],
    ];

    /** @var array<string, string> */
    private const array MENU = [
        'manpower.view' => 'manpower.report.view',
        'manpower.manage' => 'manpower.supplier-workers.view',
        'manpower.approve' => 'manpower.approvals.view',
        'manpower.correct' => 'manpower.issues.view',
        'manpower.absent' => 'manpower.absent.view',
        'manpower.month' => 'manpower.month.view',
        'manpower.team' => 'manpower.team.view',
        'attendance.view' => 'attendance.other-site.view',
        'attendance.devices' => 'attendance.devices.view',
        'transfers.approve' => 'attendance.transfer-requests.view',
    ];

    /**
     * Each page has its own permission now.
     *
     * @var list<array{0: string, 1: string|null, 2: string}>
     */
    private const array LINKS = [
        ['/attendance/daily', 'manpower.view', 'attendance.daily.view'],
        ['/manpower/timesheets', 'manpower.view', 'manpower.timesheets.view'],
        ['/manpower/month', 'manpower.view', 'manpower.month.view'],
        ['/manpower/zones', 'manpower.manage', 'manpower.zones.view'],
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
