<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Menu Manager pick-lists (Admin > Settings > Menu)
|--------------------------------------------------------------------------
| GET /api/v1/admin/menu-items/options sends these to the Angular form.
|
| routes: the Angular pages a menu link can open. Keep in step with the
|         frontend's app.routes.ts / admin.routes.ts: a route missing here can
|         still be saved (any path that starts with "/"), but the dropdown
|         offers only these, so admins do not type a route that 404s.
| icons:  a short list of Material Symbols names for the icon picker. Any
|         other Material Symbols name (lower case, digits, "_") is accepted.
*/

return [
    'routes' => [
        ['path' => '/dashboard', 'label' => 'Dashboard'],
        ['path' => '/employees', 'label' => 'Employees'],
        ['path' => '/employees/new', 'label' => 'Employees: add employee'],
        ['path' => '/org-chart', 'label' => 'Organisation chart'],
        ['path' => '/standard-structure', 'label' => 'Standard structure'],
        ['path' => '/projects', 'label' => 'Projects'],
        ['path' => '/staff-requirement', 'label' => 'Staff requirement'],
        ['path' => '/towers', 'label' => 'Towers & departments'],
        ['path' => '/attendance/other-site', 'label' => 'At another site'],
        ['path' => '/attendance/transfers', 'label' => 'Transfer requests'],
        ['path' => '/inductions', 'label' => 'Inductions'],
        ['path' => '/certificates', 'label' => 'Certificates'],
        ['path' => '/incidents', 'label' => 'Incidents'],
        ['path' => '/incidents/new', 'label' => 'Incidents: report incident'],
        ['path' => '/medical', 'label' => 'Medical'],
        ['path' => '/qr-stickers', 'label' => 'QR & Stickers'],
        ['path' => '/scan', 'label' => 'Scan helmet'],
        ['path' => '/import', 'label' => 'Import'],
        ['path' => '/reports', 'label' => 'Reports'],
        ['path' => '/admin/users', 'label' => 'Admin: Users'],
        ['path' => '/admin/roles', 'label' => 'Admin: Roles'],
        ['path' => '/admin/settings', 'label' => 'Admin: Settings & alert rules'],
        ['path' => '/admin/settings/menu', 'label' => 'Admin: Menu manager'],
        ['path' => '/admin/audit', 'label' => 'Admin: Audit log'],
    ],

    'icons' => [
        'dashboard', 'home', 'badge', 'group', 'person', 'school', 'workspace_premium', 'report',
        'medical_services', 'health_and_safety', 'qr_code_2', 'qr_code_scanner', 'upload_file',
        'download', 'bar_chart', 'analytics', 'description', 'folder', 'admin_panel_settings',
        'shield_person', 'apartment', 'settings', 'menu', 'notifications', 'history', 'event',
        'calendar_month', 'assignment', 'checklist', 'construction', 'engineering', 'warning',
        'info', 'help', 'link', 'open_in_new', 'list', 'table_view', 'search', 'mail',
        'account_tree', 'domain', 'groups', 'schema',
    ],
];
