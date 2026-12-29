<?php

declare(strict_types=1);

/*
| Starting sidebar menu. After seeding, admins change the menu in the
| database (Admin > Settings > Menu); this file only fills an empty table.
|
| permission: a key from config/permissions.php, or null = everyone signed in.
| icon:       a Material Symbols name.
| active:     false = in the menu table but hidden until an admin shows it.
| Order in this file = sort_order.
*/
return [
    ['type' => 'link', 'label' => 'Dashboard', 'icon' => 'dashboard', 'route' => '/dashboard', 'permission' => 'dashboard.overview.view'],

    ['type' => 'link', 'label' => 'Employees', 'icon' => 'badge', 'route' => '/employees', 'permission' => 'employees.list.view'],

    ['type' => 'group', 'label' => 'Attendance', 'icon' => 'schedule', 'children' => [
        ['type' => 'link', 'label' => 'Daily attendance', 'icon' => 'event_available', 'route' => '/attendance/daily', 'permission' => 'manpower.view'],
        ['type' => 'link', 'label' => 'At another site', 'icon' => 'wrong_location', 'route' => '/attendance/other-site', 'permission' => 'attendance.view', 'active' => false],
        ['type' => 'link', 'label' => 'Transfer requests', 'icon' => 'move_location', 'route' => '/attendance/transfers', 'permission' => 'transfers.approve', 'active' => false],
        ['type' => 'link', 'label' => 'Supplier workers', 'icon' => 'group_add', 'route' => '/manpower/supplier-workers', 'permission' => 'manpower.manage'],
        ['type' => 'link', 'label' => 'Project zones', 'icon' => 'grid_view', 'route' => '/manpower/zones', 'permission' => 'manpower.manage'],
        ['type' => 'link', 'label' => 'My team', 'icon' => 'groups', 'route' => '/manpower/team', 'permission' => 'manpower.team'],
        ['type' => 'link', 'label' => 'Team approvals', 'icon' => 'fact_check', 'route' => '/manpower/approvals', 'permission' => 'manpower.approve'],
        ['type' => 'link', 'label' => 'Attendance issues', 'icon' => 'rule', 'route' => '/manpower/problems', 'permission' => 'manpower.correct'],
        ['type' => 'link', 'label' => 'Manpower report', 'icon' => 'summarize', 'route' => '/manpower/report', 'permission' => 'manpower.view'],
        ['type' => 'link', 'label' => 'Timesheets', 'icon' => 'compare_arrows', 'route' => '/manpower/timesheets', 'permission' => 'manpower.view'],
        ['type' => 'link', 'label' => 'Monthly record', 'icon' => 'calendar_month', 'route' => '/manpower/month', 'permission' => 'manpower.view'],
    ]],

    ['type' => 'group', 'label' => 'Records', 'icon' => 'assignment', 'children' => [
        ['type' => 'link', 'label' => 'Inductions', 'icon' => 'school', 'route' => '/inductions', 'permission' => 'safety.inductions.view'],
        ['type' => 'link', 'label' => 'Certificates', 'icon' => 'workspace_premium', 'route' => '/certificates', 'permission' => 'safety.certificates.view'],
        ['type' => 'link', 'label' => 'Incidents', 'icon' => 'report', 'route' => '/incidents', 'permission' => 'safety.incidents.view'],
        ['type' => 'link', 'label' => 'Medical', 'icon' => 'medical_services', 'route' => '/medical', 'permission' => 'medical.screenings.view'],
    ]],

    ['type' => 'group', 'label' => 'PPE', 'icon' => 'safety_check', 'children' => [
        ['type' => 'link', 'label' => 'Issue PPE', 'icon' => 'assignment_ind', 'route' => '/ppe/issue', 'permission' => 'ppe.given.add'],
        ['type' => 'link', 'label' => 'Expiring PPE', 'icon' => 'event_busy', 'route' => '/ppe/expiring', 'permission' => 'ppe.reports.view'],
        ['type' => 'link', 'label' => 'Subcontractor PPE', 'icon' => 'engineering', 'route' => '/ppe/subcontractors', 'permission' => 'ppe.subcontractors.view'],
        ['type' => 'link', 'label' => 'PPE register', 'icon' => 'menu_book', 'route' => '/ppe/register', 'permission' => 'ppe.given.view'],
        ['type' => 'link', 'label' => 'Monthly PPE report', 'icon' => 'calendar_month', 'route' => '/ppe/monthly', 'permission' => 'ppe.reports.view'],
        ['type' => 'link', 'label' => 'Project stock', 'icon' => 'local_shipping', 'route' => '/ppe/allotments', 'permission' => 'ppe.stock.view'],
        ['type' => 'link', 'label' => 'PPE items', 'icon' => 'inventory_2', 'route' => '/ppe/settings', 'permission' => 'ppe.items.view'],
        ['type' => 'link', 'label' => 'PPE reasons', 'icon' => 'rule', 'route' => '/ppe/reasons', 'permission' => 'ppe.reasons.view'],
        ['type' => 'link', 'label' => 'Standard kits', 'icon' => 'checklist', 'route' => '/ppe/kits', 'permission' => 'ppe.kits.view'],
    ]],

    ['type' => 'group', 'label' => 'Tools', 'icon' => 'handyman', 'children' => [
        ['type' => 'link', 'label' => 'QR & Stickers', 'icon' => 'qr_code_2', 'route' => '/qr-stickers', 'permission' => 'qr.tags.view'],
        ['type' => 'link', 'label' => 'Scan helmet', 'icon' => 'qr_code_scanner', 'route' => '/scan', 'permission' => 'qr.tags.scan'],
        ['type' => 'link', 'label' => 'Import', 'icon' => 'upload_file', 'route' => '/import', 'permission' => 'employees.list.import'],
        ['type' => 'link', 'label' => 'Reports', 'icon' => 'bar_chart', 'route' => '/reports', 'permission' => 'employees.list.export'],
    ]],

    ['type' => 'group', 'label' => 'Admin', 'icon' => 'admin_panel_settings', 'children' => [
        ['type' => 'link', 'label' => 'Users', 'icon' => 'group', 'route' => '/admin/users', 'permission' => 'users.manage'],
        ['type' => 'link', 'label' => 'Roles', 'icon' => 'shield_person', 'route' => '/admin/roles', 'permission' => 'roles.manage'],
        ['type' => 'link', 'label' => 'Projects', 'icon' => 'apartment', 'route' => '/admin/projects', 'permission' => 'settings.manage'],
        ['type' => 'group', 'label' => 'Settings', 'icon' => 'settings', 'children' => [
            ['type' => 'link', 'label' => 'Menu', 'icon' => 'menu', 'route' => '/admin/settings/menu', 'permission' => 'menu.manage'],
            ['type' => 'link', 'label' => 'Document types', 'icon' => 'description', 'route' => '/admin/settings/document-types', 'permission' => 'settings.manage'],
            ['type' => 'link', 'label' => 'Alert rules', 'icon' => 'notifications', 'route' => '/admin/settings/alert-rules', 'permission' => 'settings.manage'],
        ]],
        ['type' => 'link', 'label' => 'Audit log', 'icon' => 'history', 'route' => '/admin/audit', 'permission' => 'audit.view'],
        ['type' => 'link', 'label' => 'ERP sync', 'icon' => 'sync', 'route' => '/admin/erp-sync', 'permission' => 'erp.sync'],
        ['type' => 'link', 'label' => 'Punch devices', 'icon' => 'fingerprint', 'route' => '/admin/punch-devices', 'permission' => 'attendance.devices', 'active' => false],
    ]],
];
