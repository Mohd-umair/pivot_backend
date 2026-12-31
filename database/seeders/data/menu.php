<?php

declare(strict_types=1);

/*
| Starting sidebar menu. After seeding, admins change the menu in the
| database (Admin > Settings > Menu); this file only fills an empty table.
|
| permission: a key from config/permissions.php, or null = everyone signed in.
| icon:       a Material Symbols name.
| active:     false = in the menu table but hidden until an admin shows it.
| Order in this file = sort_order (10, 20, ...). An entry added later between two
| others takes 'sort' (for example 25), so the entries after it keep their number.
*/
return [
    ['type' => 'link', 'label' => 'Dashboard', 'icon' => 'dashboard', 'route' => '/dashboard', 'permission' => 'dashboard.overview.view'],

    ['type' => 'link', 'label' => 'Employees', 'icon' => 'badge', 'route' => '/employees', 'permission' => 'employees.list.view'],

    // What is set per project.
    ['type' => 'group', 'label' => 'Projects', 'icon' => 'apartment', 'sort' => 25, 'children' => [
        ['type' => 'link', 'label' => 'Projects', 'icon' => 'apartment', 'route' => '/projects', 'permission' => 'admin.projects.view'],
        ['type' => 'link', 'label' => 'Staff requirement', 'icon' => 'groups', 'route' => '/staff-requirement', 'permission' => 'org-chart.requirement.view'],
        ['type' => 'link', 'label' => 'Towers & departments', 'icon' => 'domain', 'route' => '/towers', 'permission' => 'org-chart.towers.view'],
    ]],

    // The chart, and what is the same for all projects.
    ['type' => 'group', 'label' => 'Organisation', 'icon' => 'account_tree', 'children' => [
        ['type' => 'link', 'label' => 'Organisation chart', 'icon' => 'account_tree', 'route' => '/org-chart', 'permission' => 'org-chart.chart.view'],
        ['type' => 'link', 'label' => 'Standard structure', 'icon' => 'schema', 'route' => '/standard-structure', 'permission' => 'org-chart.designations.view'],
    ]],

    ['type' => 'group', 'label' => 'Attendance', 'icon' => 'schedule', 'children' => [
        ['type' => 'link', 'label' => 'Daily attendance', 'icon' => 'event_available', 'route' => '/attendance/daily', 'permission' => 'attendance.daily.view'],
        ['type' => 'link', 'label' => 'At another site', 'icon' => 'wrong_location', 'route' => '/attendance/other-site', 'permission' => 'attendance.other-site.view', 'active' => false],
        ['type' => 'link', 'label' => 'Transfer requests', 'icon' => 'move_location', 'route' => '/attendance/transfers', 'permission' => 'attendance.transfer-requests.view', 'active' => false],
        ['type' => 'link', 'label' => 'Supplier workers', 'icon' => 'group_add', 'route' => '/manpower/supplier-workers', 'permission' => 'manpower.supplier-workers.view'],
        ['type' => 'link', 'label' => 'Project zones', 'icon' => 'grid_view', 'route' => '/manpower/zones', 'permission' => 'manpower.zones.view'],
        ['type' => 'link', 'label' => 'My team', 'icon' => 'groups', 'route' => '/manpower/team', 'permission' => 'manpower.team.view'],
        ['type' => 'link', 'label' => 'Team approvals', 'icon' => 'fact_check', 'route' => '/manpower/approvals', 'permission' => 'manpower.approvals.view'],
        ['type' => 'link', 'label' => 'Attendance issues', 'icon' => 'rule', 'route' => '/manpower/problems', 'permission' => 'manpower.issues.view'],
        ['type' => 'link', 'label' => 'Manpower report', 'icon' => 'summarize', 'route' => '/manpower/report', 'permission' => 'manpower.report.view'],
        ['type' => 'link', 'label' => 'Timesheets', 'icon' => 'compare_arrows', 'route' => '/manpower/timesheets', 'permission' => 'manpower.timesheets.view'],
        ['type' => 'link', 'label' => 'Monthly record', 'icon' => 'calendar_month', 'route' => '/manpower/month', 'permission' => 'manpower.month.view'],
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
        ['type' => 'link', 'label' => 'Users', 'icon' => 'group', 'route' => '/admin/users', 'permission' => 'admin.users.view'],
        ['type' => 'link', 'label' => 'Roles', 'icon' => 'shield_person', 'route' => '/admin/roles', 'permission' => 'admin.roles.view'],
        ['type' => 'group', 'label' => 'Settings', 'icon' => 'settings', 'children' => [
            ['type' => 'link', 'label' => 'Menu', 'icon' => 'menu', 'route' => '/admin/settings/menu', 'permission' => 'admin.menu.view'],
            ['type' => 'link', 'label' => 'Document types', 'icon' => 'description', 'route' => '/admin/settings/document-types', 'permission' => 'admin.settings.view'],
            ['type' => 'link', 'label' => 'Alert rules', 'icon' => 'notifications', 'route' => '/admin/settings/alert-rules', 'permission' => 'admin.alert-rules.view'],
        ]],
        ['type' => 'link', 'label' => 'Audit log', 'icon' => 'history', 'route' => '/admin/audit', 'permission' => 'admin.audit.view'],
        ['type' => 'link', 'label' => 'ERP sync', 'icon' => 'sync', 'route' => '/admin/erp-sync', 'permission' => 'admin.erp.view'],
        ['type' => 'link', 'label' => 'Punch devices', 'icon' => 'fingerprint', 'route' => '/admin/punch-devices', 'permission' => 'attendance.devices.view', 'active' => false],
    ]],
];
