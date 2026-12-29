<?php

declare(strict_types=1);

use App\Services\Auth\PermissionReplacer;
use Illuminate\Database\Migrations\Migration;

/**
 * Step 5 of module > feature > action: Administration, the last module. Each
 * role keeps what it could do; what it held is kept in role_permission_backups.
 *
 * Deploy: backend and frontend together, then `php artisan permissions:sync`.
 */
return new class extends Migration
{
    private const string BATCH = 'admin';

    /** @var array<string, list<string>> */
    private const array MAP = [
        'users.manage' => ['admin.users.view', 'admin.users.add', 'admin.users.edit', 'admin.users.status', 'admin.users.reset-password', 'admin.users.unlock', 'admin.users.assign'],
        'roles.manage' => ['admin.roles.view', 'admin.roles.add', 'admin.roles.edit', 'admin.roles.delete'],
        'settings.manage' => ['admin.projects.view', 'admin.projects.add', 'admin.projects.edit', 'admin.settings.view', 'admin.settings.edit', 'admin.alert-rules.view', 'admin.alert-rules.add', 'admin.alert-rules.edit', 'admin.alert-rules.delete'],
        'menu.manage' => ['admin.menu.view', 'admin.menu.add', 'admin.menu.edit', 'admin.menu.delete'],
        'audit.view' => ['admin.audit.view'],
        'erp.sync' => ['admin.erp.view', 'admin.erp.export', 'admin.erp.sync'],
    ];

    /** @var array<string, string> */
    private const array MENU = [
        'users.manage' => 'admin.users.view',
        'roles.manage' => 'admin.roles.view',
        'settings.manage' => 'admin.settings.view',
        'menu.manage' => 'admin.menu.view',
        'audit.view' => 'admin.audit.view',
        'erp.sync' => 'admin.erp.view',
    ];

    /**
     * Each page has its own permission now.
     *
     * @var list<array{0: string, 1: string|null, 2: string}>
     */
    private const array LINKS = [
        ['/admin/projects', 'settings.manage', 'admin.projects.view'],
        ['/admin/settings/alert-rules', 'settings.manage', 'admin.alert-rules.view'],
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
