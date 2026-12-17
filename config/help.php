<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| In-app help: what a signed-in user can do on each page
|--------------------------------------------------------------------------
| The (?) icon on every page shows the actions of THAT page the user may do;
| the global help (top bar) shows every page. GET /api/v1/me/help builds it
| from the user's permissions, so it never names a role: a role an admin
| creates tomorrow gets correct help the moment it is assigned.
|
| KEEP THIS FILE IN STEP WITH THE CODE (see CLAUDE.md): a change that adds,
| removes or moves what a user can do must update the matching page here in
| the same pull request. The frontend picks the page by the route's
| `data.help` key, which must be one of the keys below.
|
| Page:   key => [title, route, intro, actions]
| Action: text      what the user can do, in plain words
|         permission one key, or a list (any one is enough); omit it for
|                    something every signed-in user can do
|         company_wide (optional) true when the action needs the permission
|                    on ALL projects (e.g. the Excel import). Admin
|                    permissions are company-wide anyway (catalog flag).
|
| Order: pages appear in the global help in this order.
| Wording: plain English, no "HR / HSE / Medical" labels (manager's rule).
*/

return [
    'pages' => [
        'dashboard' => [
            'title' => 'Dashboard',
            'route' => '/dashboard',
            'intro' => 'Your start page: totals and what needs attention on your projects.',
            'actions' => [
                ['text' => 'See your active employees, the Labour / Staff mix, and ID documents that are expired or expiring.', 'permission' => 'employees.view'],
                ['text' => 'See "Needs action": the most urgent workers first, with a Review button that opens their profile.', 'permission' => 'employees.view'],
                ['text' => 'Pick one project in the top bar to narrow every figure on the page.', 'permission' => 'employees.view'],
                ['text' => 'See induction compliance (the share of workers whose induction is valid or due soon), marked On track at 90% or more, Needs attention from 60%, and Critical below 60%.', 'permission' => 'hse.view'],
                ['text' => 'See refreshers due soon or overdue and certificates expiring, and a warning when workers have no induction recorded.', 'permission' => 'hse.view'],
                ['text' => 'See compliance by project as a table or a chart; the largest 8 projects show first, "View all projects" shows the rest.', 'permission' => 'hse.view'],
                ['text' => 'Open the list of workers with no induction ("See who\'s missing" or "View employees").', 'permission' => 'hse.view'],
                ['text' => 'Record an induction for workers (Record induction).', 'permission' => 'hse.edit'],
                ['text' => 'Download the compliance report as Excel (Export report).', 'permission' => 'reports.export'],
                ['text' => 'Import the HR Excel file from the warning banner (Import records).', 'permission' => 'import.run', 'company_wide' => true],
            ],
        ],

        'employees' => [
            'title' => 'Employees',
            'route' => '/employees',
            'intro' => 'The list of workers and staff on your projects.',
            'actions' => [
                ['text' => 'Search by employee number, name or helmet tag, and filter the list.', 'permission' => 'employees.view'],
                ['text' => 'Open an employee to see their profile.', 'permission' => 'employees.view'],
                ['text' => 'See induction status in the list.', 'permission' => 'hse.view'],
                ['text' => 'Add a new employee.', 'permission' => 'hr.edit'],
                ['text' => 'Select employees and transfer them to another project.', 'permission' => 'hr.edit'],
                ['text' => 'Download the list as Excel.', 'permission' => 'reports.export'],
                ['text' => 'Import the HR Excel file.', 'permission' => 'import.run', 'company_wide' => true],
            ],
        ],

        'employees.profile' => [
            'title' => 'Employee profile',
            'route' => '/employees/:id',
            'intro' => 'Everything about one employee on a single page.',
            'actions' => [
                ['text' => 'See the employee at a glance: compliance, emergency contact and helmet tag, then personal details, emergency contacts, project history and change history.', 'permission' => 'employees.view'],
                ['text' => 'Click a part in the "Profile incomplete" strip to jump to what is still missing.', 'permission' => 'employees.view'],
                ['text' => 'Open or fold the lower sections; the page remembers your choice.', 'permission' => 'employees.view'],
                ['text' => 'Copy the helmet tag code, or click it to open the scan card.', 'permission' => 'employees.view'],
                ['text' => 'Edit personal details, photo and emergency contacts.', 'permission' => 'hr.edit'],
                ['text' => 'Add, update and remove ID documents (passport, Emirates ID, visa).', 'permission' => 'hr.edit'],
                ['text' => 'A passport needs both front and back images; you can replace an image but not remove it.', 'permission' => 'hr.edit'],
                ['text' => 'Transfer the employee to another project (Transfer on Project assignments, or the more menu at the top).', 'permission' => 'hr.edit'],
                ['text' => 'Delete the employee record.', 'permission' => 'hr.edit'],
                ['text' => 'Show full passport, Emirates ID and visa numbers (every view is logged).', 'permission' => 'sensitive.view'],
                ['text' => 'See induction, training, certificates, PPE, violations and incidents.', 'permission' => 'hse.view'],
                ['text' => 'Record and update induction, training, certificates, PPE and violations.', 'permission' => 'hse.edit'],
                ['text' => 'Issue, reissue or revoke the helmet QR tag, and print it.', 'permission' => 'qr.manage'],
                ['text' => 'See the fitness result and date of the latest screenings.', 'permission' => ['medical.summary', 'medical.view']],
                ['text' => 'See screenings, diseases and the health register (every view is logged).', 'permission' => 'medical.view'],
                ['text' => 'Record screenings, diseases and health register details.', 'permission' => 'medical.edit'],
            ],
        ],

        'employees.form' => [
            'title' => 'Add or edit employee',
            'route' => '/employees/new',
            'intro' => 'A step-by-step form for one employee.',
            'actions' => [
                ['text' => 'Add a new employee to a project you look after.', 'permission' => 'hr.edit'],
                ['text' => 'Change an employee\'s personal, job and location details.', 'permission' => 'hr.edit'],
            ],
        ],

        'import' => [
            'title' => 'Import HR list',
            'route' => '/import',
            'intro' => 'Bring the HR Excel file into the system.',
            'actions' => [
                ['text' => 'Upload the Excel file and check it before anything changes.', 'permission' => 'import.run', 'company_wide' => true],
                ['text' => 'See the new, changed and wrong rows, and download the errors.', 'permission' => 'import.run', 'company_wide' => true],
                ['text' => 'Apply the import, and see earlier imports.', 'permission' => 'import.run', 'company_wide' => true],
            ],
        ],

        'inductions' => [
            'title' => 'Induction register',
            'route' => '/inductions',
            'intro' => 'Who has done the site induction, and who is due.',
            'actions' => [
                ['text' => 'See the induction register and filter it by status and date.', 'permission' => 'hse.view'],
                ['text' => 'Record attendance for an induction session (many workers at once).', 'permission' => 'hse.edit'],
            ],
        ],

        'certificates' => [
            'title' => 'Certificates',
            'route' => '/certificates',
            'intro' => 'Training certificates of your workers and when they expire.',
            'actions' => [
                ['text' => 'See all certificates and find the ones expiring soon or expired.', 'permission' => 'hse.view'],
                ['text' => 'Add or renew a certificate from the employee\'s profile.', 'permission' => 'hse.edit'],
            ],
        ],

        'incidents' => [
            'title' => 'Incidents',
            'route' => '/incidents',
            'intro' => 'Accidents, near misses and other site incidents.',
            'actions' => [
                ['text' => 'See the incidents and open one to read it.', 'permission' => 'hse.view'],
                ['text' => 'Report a new incident.', 'permission' => 'hse.edit'],
                ['text' => 'Update, close or delete an incident.', 'permission' => 'hse.edit'],
            ],
        ],

        'qr' => [
            'title' => 'QR & stickers',
            'route' => '/qr-stickers',
            'intro' => 'Helmet QR tags and sticker sheets for the workers on your projects.',
            'actions' => [
                ['text' => 'See how many workers have no tag, a tag not printed yet, or a printed tag.', 'permission' => 'qr.manage'],
                ['text' => 'Filter by tag state, search by name, employee no or tag code, and include workers who left.', 'permission' => 'qr.manage'],
                ['text' => 'Tick workers, or "Select all" that match (up to 180), to build a sticker sheet.', 'permission' => 'qr.manage'],
                ['text' => 'Preview the A4 sticker sheet, or download it as a PDF to print (this marks the tags as printed).', 'permission' => 'qr.manage'],
                ['text' => 'Issue a tag, give a new code when a helmet is lost, or revoke a tag.', 'permission' => 'qr.manage'],
            ],
        ],

        'scan' => [
            'title' => 'Scan helmet',
            'route' => '/scan',
            'intro' => 'Scan a helmet QR tag with the phone camera.',
            'actions' => [
                ['text' => 'Scan a helmet and see the full emergency card (contacts, blood group).', 'permission' => 'qr.scan'],
            ],
        ],

        'medical' => [
            'title' => 'Medical worklist',
            'route' => '/medical',
            'intro' => 'Workers whose medical screenings are due or missing.',
            'actions' => [
                ['text' => 'See the worklist and filter it.', 'permission' => 'medical.view'],
                ['text' => 'Record a screening straight from the list.', 'permission' => 'medical.edit'],
            ],
        ],

        'reports' => [
            'title' => 'Reports',
            'route' => '/reports',
            'intro' => 'Excel downloads for your projects.',
            'actions' => [
                ['text' => 'Download the employee list as Excel (with the list\'s filters).', 'permission' => 'reports.export'],
                ['text' => 'Download the compliance report as Excel.', 'permission' => 'reports.export'],
            ],
        ],

        'admin.users' => [
            'title' => 'Users',
            'route' => '/admin/users',
            'intro' => 'Who can sign in, and what they can do on which projects.',
            'actions' => [
                ['text' => 'Add a user and give them a one-time password.', 'permission' => 'users.manage'],
                ['text' => 'Grant or remove a role on all projects or on one project, with start and end dates.', 'permission' => 'users.manage'],
                ['text' => 'Deactivate or reactivate a user, reset their password, or unlock them.', 'permission' => 'users.manage'],
            ],
        ],

        'admin.roles' => [
            'title' => 'Roles',
            'route' => '/admin/roles',
            'intro' => 'Roles are named sets of permissions that you give to users.',
            'actions' => [
                ['text' => 'Create, clone and edit roles and choose their permissions.', 'permission' => 'roles.manage'],
                ['text' => 'Preview what a role will see, and deactivate or delete a role.', 'permission' => 'roles.manage'],
            ],
        ],

        'admin.settings' => [
            'title' => 'Settings',
            'route' => '/admin/settings',
            'intro' => 'System settings and alert rules.',
            'actions' => [
                ['text' => 'Change the system settings.', 'permission' => 'settings.manage'],
                ['text' => 'Create and edit alert rules, and preview who they would warn.', 'permission' => 'settings.manage'],
            ],
        ],

        'admin.menu' => [
            'title' => 'Sidebar menu',
            'route' => '/admin/settings/menu',
            'intro' => 'The items in the left sidebar.',
            'actions' => [
                ['text' => 'Add, edit, reorder and delete sidebar items.', 'permission' => 'menu.manage'],
                ['text' => 'Restore deleted items.', 'permission' => 'menu.manage'],
            ],
        ],

        'admin.audit' => [
            'title' => 'Audit log',
            'route' => '/admin/audit',
            'intro' => 'A record of who changed or viewed what.',
            'actions' => [
                ['text' => 'See every change: who, when, and old and new values.', 'permission' => 'audit.view'],
                ['text' => 'See who viewed sensitive data (ID numbers, medical records, exports).', 'permission' => 'audit.view'],
            ],
        ],

        'account' => [
            'title' => 'My account',
            'route' => '/change-password',
            'intro' => 'Your own sign-in.',
            'actions' => [
                ['text' => 'Change your password.'],
                ['text' => 'Pick a project in the top bar to see only that project.'],
                ['text' => 'Switch between light and dark mode.'],
            ],
        ],
    ],
];
