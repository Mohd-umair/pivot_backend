<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Permission catalog
|--------------------------------------------------------------------------
| The ONLY code-defined list of access rights. Each permission guards real
| code, so adding a feature adds its permissions here. Run
| `php artisan permissions:sync` on deploy to push new ones to the database.
|
| Roles are NOT defined here: they are data, created in the Admin UI.
*/

return [
    'guard' => 'web',

    'modules' => [
        'employees' => [
            'label' => 'Employees',
            'permissions' => [
                'employees.view' => ['label' => 'View employees', 'description' => 'See the employee list and basic profile.'],
                'hr.edit' => ['label' => 'Edit HR part', 'description' => 'Personal, emergency and location data.'],
                'sensitive.view' => ['label' => 'View sensitive IDs', 'description' => 'Passport, Emirates ID and visa numbers. Every view is logged.'],
                'import.run' => ['label' => 'Run Excel import', 'description' => 'Upload the HR list and apply it.'],
            ],
        ],
        'hse' => [
            'label' => 'HSE',
            'permissions' => [
                'hse.view' => ['label' => 'View HSE part', 'description' => 'See induction, training, violations and incidents, and the PPE given to a worker on their profile (read only). Without it the profile and the menu leave out induction, training, violations and incidents.'],
                // `includes`: holding this permission also grants those (you cannot edit what you cannot see).
                'hse.edit' => ['label' => 'Edit HSE part', 'description' => 'Record induction, training, violations and incidents. Includes View HSE part. Giving PPE needs Give PPE.', 'includes' => ['hse.view']],
                'qr.manage' => ['label' => 'Manage helmet QR', 'description' => 'Issue, revoke and print helmet tags.'],
                'qr.scan' => ['label' => 'Scan helmet QR', 'description' => 'See the full emergency card after a scan.'],
            ],
        ],
        'medical' => [
            'label' => 'Medical',
            'permissions' => [
                'medical.view' => ['label' => 'View medical data', 'description' => 'Screenings, diseases and health register. Every view is logged.'],
                'medical.edit' => ['label' => 'Edit medical data', 'description' => 'Record screenings and diseases.'],
                'medical.summary' => ['label' => 'Medical summary', 'description' => 'Fitness result and date of the latest screenings only; no notes, diseases or files.'],
            ],
        ],
        'reports' => [
            'label' => 'Reports',
            'permissions' => [
                'reports.export' => ['label' => 'Export reports', 'description' => 'Download employee and compliance lists as Excel.'],
            ],
        ],
        'ppe' => [
            'label' => 'PPE',
            // Can be granted per project: a site storekeeper works on their own project only.
            'permissions' => [
                'ppe.view' => ['label' => 'View PPE', 'description' => 'Open the PPE pages: the PPE given to workers, when it expires, and project stock.'],
                'ppe.issue' => ['label' => 'Give PPE', 'description' => 'Record PPE given to a worker, on the PPE pages and on the worker\'s profile. The only permission that allows it. Includes View PPE.', 'includes' => ['ppe.view']],
            ],
        ],
        'admin' => [
            'label' => 'Administration',
            // Admin rights act on the whole system, so a project-level grant
            // of these permissions is ignored: only company-wide counts.
            'company_wide_only' => true,
            'permissions' => [
                'users.manage' => ['label' => 'Manage users', 'description' => 'Invite users and assign roles per project.'],
                'roles.manage' => ['label' => 'Manage roles', 'description' => 'Create roles and edit their permissions.'],
                'settings.manage' => ['label' => 'Manage settings', 'description' => 'Projects and departments, lookups, alert rules and system settings.'],
                'menu.manage' => ['label' => 'Manage sidebar menu', 'description' => 'Add, edit, reorder and delete sidebar menu items (Admin > Settings > Menu).'],
                'audit.view' => ['label' => 'View audit log', 'description' => 'See who changed or viewed what.'],
                'erp.sync' => ['label' => 'ERP sync', 'description' => 'See the ERP employee sync runs and their problems, and start a sync now (Admin > ERP sync).'],
            ],
        ],

        'transfers' => [
            'label' => 'Transfers',
            // Can be granted per project: a site manager decides who joins their own site.
            'permissions' => [
                'transfers.approve' => ['label' => 'Approve transfer requests', 'description' => 'Press OK or Reject when a worker of another project punches at this site. Gets an alert for each new request.'],
            ],
        ],

        'attendance' => [
            'label' => 'Site attendance',
            // The list compares every project, so only a company-wide grant counts.
            'company_wide_only' => true,
            'permissions' => [
                'attendance.view' => ['label' => 'View workers at another site', 'description' => 'See workers who punch at another site than their current project. Also needs View employees.'],
                'attendance.devices' => ['label' => 'Set up punch devices', 'description' => 'Choose the project of each punch device and update the punches. Includes View workers at another site.', 'includes' => ['attendance.view']],
            ],
        ],

        'manpower' => [
            'label' => 'Manpower',
            // Can be granted per project: a timekeeper or engineer sees their own site only.
            'permissions' => [
                'manpower.view' => ['label' => 'View daily attendance', 'description' => 'See who worked on a day, with in, out and hours from the punch machines, the daily manpower report, the supplier timesheets and the monthly record.'],
                'manpower.manage' => ['label' => 'Set up zones and supplier workers', 'description' => 'Add and change the zones of a project and the workers of labour suppliers. Includes View daily attendance.', 'includes' => ['manpower.view']],
                'manpower.approve' => ['label' => 'Approve teams', 'description' => 'For an engineer: check the team a foreman sends for a day, then approve it or send it back with a reason.'],
                'manpower.correct' => ['label' => 'Correct attendance', 'description' => 'For a timekeeper: settle missing punches and people without a foreman, and upload the suppliers\' timesheets and settle what differs, each with a reason. Includes View daily attendance.', 'includes' => ['manpower.view']],
                'manpower.absent' => ['label' => 'Confirm absent list', 'description' => 'For the head of a project: confirm who was absent on a day. Includes View daily attendance.', 'includes' => ['manpower.view']],
                'manpower.month' => ['label' => 'Confirm month', 'description' => 'For the head of a project: confirm the manpower record of a month, which closes it, or open it again. Includes View daily attendance.', 'includes' => ['manpower.view']],
                'manpower.team' => ['label' => 'Choose own team', 'description' => 'For a foreman: choose the workers who work with them on a day, with the zone and the category.'],
            ],
        ],

        'ppe_setup' => [
            'label' => 'PPE setup',
            // The item list is shared by every project, so only a company-wide grant counts.
            'company_wide_only' => true,
            'permissions' => [
                'ppe.settings' => ['label' => 'Set up PPE', 'description' => 'Items, variants (colour, size, labour/staff), ERP item codes and validity.'],
                // Central store: sees every project's PPE and stock, so it includes View PPE (company-wide).
                'ppe.allot' => ['label' => 'Send PPE to projects', 'description' => 'Record PPE the central store sends to a project and see every project\'s stock. Includes View PPE.', 'includes' => ['ppe.view']],
            ],
        ],

    ],

];
