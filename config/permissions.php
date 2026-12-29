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
|
| HOW A MODULE IS WRITTEN: module > feature > actions. The key of a permission
| is `module.feature.action`, e.g. qr.tags.add:
|
|   'qr' => ['label' => 'Helmet QR', 'features' => [
|       'tags' => ['label' => 'Helmet tags', 'needs' => ['employees.list.view'], 'actions' => [
|           'view' => ['description' => '...'],
|           'add' => ['description' => '...'],
|           'print' => ['description' => '...'],
|       ]],
|   ]]
|
| - Actions: view, add, edit, delete, import, export have their own column in
|   the role editor. Any other name (print, approve, ...) is allowed too and
|   shows on a line under the feature. "edit" covers update: there is no separate update.
| - Every action brings the feature's `view` with it. An action that works
|   without the page says 'standalone' => true.
| - 'includes' => [keys] on an action: holding it grants those too.
| - 'needs' => [keys] on a feature (or an action): the page does not work
|   without them. The role editor warns when they are missing; it grants nothing.
| - 'company_wide_only' => true on a module, a feature or an action: a grant on
|   one project is ignored, only a grant on all projects counts.
| - 'label' on an action only when its name is not plain English.
|
| A NEW PERMISSION ON ANY PAGE, all in one change:
|   1. one action line here, then `php artisan permissions:sync`
|   2. guard the API with it: `can:` on the route, or a policy method
|   3. name it in config/help.php
|   4. `php artisan permissions:typescript`, put the output in the frontend and
|      hide the button with *appHasPermission or the record's `abilities`
| Tests fail when a permission is used nowhere, or when code names one that is
| not here.
|
| Modules that still have a flat `permissions` list are the old way. They move
| to features one by one; do not add new ones like that.
*/

return [
    'guard' => 'web',

    'modules' => [
        'dashboard' => [
            'label' => 'Dashboard',
            'features' => [
                'overview' => [
                    'label' => 'Overview',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'Open the dashboard. Each card shows only what the other permissions allow.'],
                    ],
                ],
            ],
        ],
        'employees' => [
            'label' => 'Employees',
            'features' => [
                'list' => [
                    'label' => 'Employee list',
                    'actions' => [
                        // Also decides which workers a user can find anywhere in the app (ProjectScope).
                        'view' => ['description' => 'See the employee list and the basic profile: name, number, position, project, photo.'],
                        'add' => ['description' => 'Add a new employee. The ID documents and emergency contacts steps need their own Add permission.'],
                        'edit' => ['description' => 'Change personal and job details, and the photo.'],
                        'delete' => ['description' => 'Delete an employee.'],
                        // The HR file spans every project. Import has its own page, so it brings no View.
                        'import' => ['description' => 'Upload the HR Excel list and apply it.', 'standalone' => true, 'needs' => [], 'company_wide_only' => true],
                        'export' => ['description' => 'Download the employee list as Excel.'],
                    ],
                ],
                'documents' => [
                    'label' => 'ID documents',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See which ID documents an employee has and when they expire. The numbers stay hidden.'],
                        'add' => ['description' => 'Add an ID document with its scanned copy.'],
                        'edit' => ['description' => 'Change an ID document or replace its copy.'],
                        'delete' => ['description' => 'Delete an ID document.'],
                        'reveal' => ['label' => 'Show number and copy', 'description' => 'See the full passport, Emirates ID and visa number and open the scanned copy. Every view is logged.'],
                    ],
                ],
                'contacts' => [
                    'label' => 'Emergency contacts',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See the emergency contacts.'],
                        'add' => ['description' => 'Add an emergency contact.'],
                        'edit' => ['description' => 'Change an emergency contact.'],
                        'delete' => ['description' => 'Delete an emergency contact.'],
                    ],
                ],
                'transfers' => [
                    'label' => 'Project transfers',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See the projects an employee worked on.'],
                        'add' => ['description' => 'Move employees to another project. Needed on both projects.'],
                    ],
                ],
            ],
        ],
        'safety' => [
            'label' => 'Safety',
            'features' => [
                'inductions' => [
                    'label' => 'Inductions',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See inductions and the induction status, on the Inductions page, the employee list, the profile and in Excel.'],
                        'add' => ['description' => 'Record an induction, for one worker or a whole session.'],
                        'edit' => ['description' => 'Change an induction.'],
                        'delete' => ['description' => 'Delete an induction.'],
                    ],
                ],
                'certificates' => [
                    'label' => 'Certificates',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See certificates, when they expire, and their scanned copies.'],
                        'add' => ['description' => 'Add a certificate.'],
                        'edit' => ['description' => 'Change a certificate or replace its copy.'],
                        'delete' => ['description' => 'Delete a certificate.'],
                    ],
                ],
                'violations' => [
                    'label' => 'Violations',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See the safety violations of a worker.'],
                        'add' => ['description' => 'Record a violation.'],
                        'edit' => ['description' => 'Change a violation.'],
                        'delete' => ['description' => 'Delete a violation.'],
                    ],
                ],
                'incidents' => [
                    'label' => 'Incidents',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See incidents and the workers involved.'],
                        'add' => ['description' => 'Report an incident.'],
                        'edit' => ['description' => 'Change an incident.'],
                        'delete' => ['description' => 'Delete an incident.'],
                    ],
                ],
                'compliance' => [
                    'label' => 'Compliance report',
                    // Without these two the report leaves out the induction and certificate columns.
                    'needs' => ['employees.list.view', 'safety.inductions.view', 'safety.certificates.view'],
                    'actions' => [
                        'export' => ['description' => 'Download the compliance report as Excel.'],
                    ],
                ],
                'worker-ppe' => [
                    'label' => 'PPE on the profile',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        // Never opens the PPE pages: those need the PPE permissions.
                        'view' => ['description' => 'See the PPE given to a worker, on their profile only.'],
                    ],
                ],
            ],
        ],
        'qr' => [
            'label' => 'Helmet QR',
            'features' => [
                'tags' => [
                    'label' => 'Helmet tags',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'Open QR & Stickers: the workers with their helmet tag, and who still needs one.'],
                        'add' => ['description' => 'Issue a tag, or a new code when a helmet is lost.'],
                        'delete' => ['description' => 'Revoke a tag, so scanning it no longer works.'],
                        'print' => ['description' => 'Preview and download the sticker sheet.'],
                        // Works from a phone camera without the page or the employee list, so it brings no View.
                        'scan' => ['description' => 'See the full emergency card after scanning a helmet.', 'standalone' => true, 'needs' => []],
                    ],
                ],
            ],
        ],
        'medical' => [
            'label' => 'Medical',
            'features' => [
                'screenings' => [
                    'label' => 'Screenings',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'Open the Medical page and see screenings with their notes. Every view is logged.'],
                        'add' => ['description' => 'Record a screening.'],
                        'edit' => ['description' => 'Change a screening.'],
                        'delete' => ['description' => 'Delete a screening.'],
                    ],
                ],
                'diseases' => [
                    'label' => 'Diseases',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See the diseases of a worker, and the medical alert after a helmet scan. Every view is logged.'],
                        'add' => ['description' => 'Record a disease.'],
                        'edit' => ['description' => 'Change a disease.'],
                        'delete' => ['description' => 'Delete a disease.'],
                    ],
                ],
                'register' => [
                    'label' => 'Health register',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See the health register of a worker and its copy. Every view is logged.'],
                        'edit' => ['description' => 'Open or change the health register and its copy.'],
                    ],
                ],
                'summary' => [
                    'label' => 'Fitness result',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See the result and date of the latest screenings only: no notes, diseases or files.'],
                    ],
                ],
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
                'attendance.view' => ['label' => 'View workers at another site', 'description' => 'See workers who punch at another site than their current project. Also needs Employee list: View.'],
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
