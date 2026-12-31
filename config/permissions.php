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
| - 'description' on a feature: the grey line under its name in the role editor.
| - 'sensitive' => true on an action, or 'sensitive' => '<a few words>' on a
|   module: the role editor marks it "Sensitive". It changes no access.
|   'when_off' on a sensitive action: what the role editor says while it is not ticked.
|
| A NEW PERMISSION ON ANY PAGE, all in one change:
|   1. one action line here, then `php artisan permissions:sync`
|   2. guard the API with it: `can:` on the route, or a policy method
|   3. name it in config/help.php
|   4. `php artisan permissions:typescript`, put the output in the frontend and
|      hide the button with *appHasPermission or the record's `abilities`
| Tests fail when a permission is used nowhere, or when code names one that is
| not here.
*/

return [
    'guard' => 'web',

    'modules' => [
        'dashboard' => [
            'label' => 'Dashboard',
            'features' => [
                'overview' => [
                    'label' => 'Overview',
                    'description' => 'Numbers and alerts on the first page',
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
                    'description' => 'Browse and open employee profiles',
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
                    'description' => 'Identity documents on the profile',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See which ID documents an employee has and when they expire. The numbers stay hidden.'],
                        'add' => ['description' => 'Add an ID document with its scanned copy.'],
                        'edit' => ['description' => 'Change an ID document or replace its copy.'],
                        'delete' => ['description' => 'Delete an ID document.'],
                        'reveal' => ['label' => 'Show number and copy', 'description' => 'See the full passport, Emirates ID and visa number and open the scanned copy. Every view is logged.', 'sensitive' => true, 'when_off' => 'Document numbers stay masked.'],
                    ],
                ],
                'contacts' => [
                    'label' => 'Emergency contacts',
                    'description' => 'Next-of-kin details on the profile',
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
                    'description' => 'Move employees between projects',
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
                    'description' => 'Site induction records',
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
                    'description' => 'Training and competency certificates',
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
                    'description' => 'Safety violations logged against workers',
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
                    'description' => 'Reported site incidents',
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
                    'description' => 'Project-wide safety compliance report',
                    // Without these two the report leaves out the induction and certificate columns.
                    'needs' => ['employees.list.view', 'safety.inductions.view', 'safety.certificates.view'],
                    'actions' => [
                        'export' => ['description' => 'Download the compliance report as Excel.'],
                    ],
                ],
                'worker-ppe' => [
                    'label' => 'PPE on the profile',
                    'description' => 'PPE issued, shown on the employee profile',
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
                    'description' => 'QR stickers on helmets and the emergency card behind them',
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
            'sensitive' => 'sensitive health data',
            'features' => [
                'screenings' => [
                    'label' => 'Screenings',
                    'description' => 'Medical screenings with their notes',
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
                    'description' => 'Diseases recorded for a worker',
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
                    'description' => 'Health register of a worker and its copy',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'See the health register of a worker and its copy. Every view is logged.'],
                        'edit' => ['description' => 'Open or change the health register and its copy.'],
                    ],
                ],
                'summary' => [
                    'label' => 'Fitness result',
                    'description' => 'Latest fitness result only, without notes',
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
            // The lists every project shares, and what the central store sends, count company-wide only.
            'features' => [
                'given' => [
                    'label' => 'PPE given to workers',
                    'description' => 'PPE register and giving PPE to workers',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'Open the PPE register, with subcontractor workers in it, and see the PPE of a worker on their profile.'],
                        'add' => ['description' => 'Give PPE to one or many workers, on Issue PPE and on the profile. The only permission that allows it.'],
                        'edit' => ['description' => 'Change a PPE record of a worker.'],
                        'delete' => ['description' => 'Delete a PPE record of a worker.'],
                        'import' => ['description' => 'Bring an old site PPE register in from Excel.'],
                        'export' => ['description' => 'Download the PPE register, and what was just given, as Excel.'],
                    ],
                ],
                'reports' => [
                    'label' => 'PPE reports',
                    'description' => 'Expiring PPE and the monthly PPE report',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'Open Expiring PPE and the Monthly PPE report, and see the PPE card on the dashboard.'],
                        'export' => ['description' => 'Download these two reports as Excel.'],
                    ],
                ],
                'subcontractors' => [
                    'label' => 'Subcontractor PPE',
                    'description' => 'PPE given to workers of subcontractors',
                    'actions' => [
                        'view' => ['description' => 'Open Subcontractor PPE: the PPE given to workers of subcontractors.'],
                        'add' => ['description' => 'Give PPE to a subcontractor worker.'],
                        'edit' => ['description' => 'Change a PPE record of a subcontractor worker.'],
                        'delete' => ['description' => 'Delete a PPE record of a subcontractor worker.'],
                    ],
                ],
                'stock' => [
                    'label' => 'Project stock',
                    'description' => 'PPE sent to a project and what is left',
                    'actions' => [
                        'view' => ['description' => 'Open Project stock: what was sent to a project, what was given, and what is left.'],
                        // The central store works for every project, so these count company-wide only.
                        'add' => ['description' => 'Record PPE the central store sends to a project.', 'company_wide_only' => true],
                        'edit' => ['description' => 'Change what was sent to a project.', 'company_wide_only' => true],
                        'delete' => ['description' => 'Delete what was sent to a project.', 'company_wide_only' => true],
                    ],
                ],
                'items' => [
                    'label' => 'PPE items',
                    'description' => 'The list of PPE items, colours and sizes',
                    'company_wide_only' => true,
                    'actions' => [
                        'view' => ['description' => 'Open the PPE item list.'],
                        'add' => ['description' => 'Add a PPE item, or a colour or size of one.'],
                        'edit' => ['description' => 'Change an item, how long it lasts, its colours, sizes and ERP codes.'],
                        'delete' => ['description' => 'Delete an item, or a colour or size of one.'],
                        'import' => ['description' => 'Bring items and ERP codes in from Excel. It can add and change items.'],
                    ],
                ],
                'reasons' => [
                    'label' => 'PPE reasons',
                    'description' => 'Reasons for giving PPE and their deduction',
                    'company_wide_only' => true,
                    'actions' => [
                        'view' => ['description' => 'Open the list of reasons for giving PPE.'],
                        'add' => ['description' => 'Add a reason.'],
                        'edit' => ['description' => 'Change a reason or its deduction.'],
                        'delete' => ['description' => 'Delete a reason.'],
                    ],
                ],
                'kits' => [
                    'label' => 'Standard kits',
                    'description' => 'Sets of items given together',
                    'company_wide_only' => true,
                    'actions' => [
                        'view' => ['description' => 'Open the list of standard kits.'],
                        'add' => ['description' => 'Add a standard kit.'],
                        'edit' => ['description' => 'Change a standard kit.'],
                        'delete' => ['description' => 'Delete a standard kit.'],
                    ],
                ],
            ],
        ],
        'attendance' => [
            'label' => 'Attendance',
            // Can be granted per project, except where a feature says otherwise.
            'features' => [
                'daily' => [
                    'label' => 'Daily attendance',
                    'description' => 'Who worked on a day, with in, out and hours',
                    'actions' => [
                        'view' => ['description' => 'Open Daily attendance: who worked on a day, with in, out and hours from the punch machines.'],
                    ],
                ],
                'other-site' => [
                    'label' => 'At another site',
                    'description' => 'Workers punching at another site than their project',
                    'needs' => ['employees.list.view'],
                    // The list compares every project, so only a company-wide grant counts.
                    'company_wide_only' => true,
                    'actions' => [
                        'view' => ['description' => 'Open At another site: workers who punch at another site than their current project.'],
                        'export' => ['description' => 'Download this list as Excel.'],
                    ],
                ],
                'transfer-requests' => [
                    'label' => 'Transfer requests',
                    'description' => 'Requests to move workers who punch at this site',
                    'actions' => [
                        'view' => ['description' => 'Open Transfer requests: workers of another project who punch at this site.'],
                        'approve' => ['description' => 'Press OK or Reject on a request. Gets an alert for each new one.'],
                    ],
                ],
                'devices' => [
                    'label' => 'Punch devices',
                    'description' => 'Punch machines and the project of each',
                    // A device can stand on several projects.
                    'company_wide_only' => true,
                    'actions' => [
                        'view' => ['description' => 'Open Punch devices: every machine, its project and the last update.'],
                        'edit' => ['description' => 'Choose the project of a punch device, one by one or with the suggestions.'],
                        'sync' => ['description' => 'Press Update now to read the punches at once.'],
                    ],
                ],
            ],
        ],
        'manpower' => [
            'label' => 'Manpower',
            // Can be granted per project: a foreman, engineer or timekeeper works on their own site only.
            'features' => [
                'team' => [
                    'label' => 'My team',
                    'description' => 'A foreman chooses and sends the team of a day',
                    'actions' => [
                        'view' => ['description' => 'For a foreman: open My team and see the workers on site.'],
                        'edit' => ['description' => 'Choose the workers of your own team, with the work area and the category, change them or remove them.'],
                        'send' => ['description' => 'Send the team of a day to the engineer. The day is closed for changes after that.'],
                    ],
                ],
                'approvals' => [
                    'label' => 'Team approvals',
                    'description' => 'An engineer approves the teams of the foremen',
                    'actions' => [
                        'view' => ['description' => 'For an engineer: open Team approvals and see the teams the foremen sent.'],
                        'approve' => ['description' => 'Approve a team, or send it back with a reason. Nobody can approve their own team.'],
                    ],
                ],
                'issues' => [
                    'label' => 'Attendance issues',
                    'description' => 'Missing punches and other attendance problems',
                    'actions' => [
                        'view' => ['description' => 'For a timekeeper: open Attendance issues and see missing punches and people without a foreman.'],
                        'add' => ['description' => 'Settle an issue: enter the times, or say that no foreman is needed.'],
                        'delete' => ['description' => 'Take back how an issue was settled.'],
                    ],
                ],
                'zones' => [
                    'label' => 'Work areas',
                    'description' => 'Work areas of a project: the places on site where teams work',
                    'actions' => [
                        'view' => ['description' => 'Open the list of work areas of a project.'],
                        'add' => ['description' => 'Add a work area.'],
                        'edit' => ['description' => 'Change a work area, its package or tower, or set it to Not in use.'],
                        'delete' => ['description' => 'Delete a work area.'],
                    ],
                ],
                'supplier-workers' => [
                    'label' => 'Supplier workers',
                    'description' => 'Workers of labour suppliers',
                    'actions' => [
                        'view' => ['description' => 'Open the list of workers of labour suppliers.'],
                        'add' => ['description' => 'Add a supplier worker.'],
                        'edit' => ['description' => 'Change a supplier worker, or set them to Left.'],
                        'delete' => ['description' => 'Delete a supplier worker.'],
                        'import' => ['description' => 'Upload the workers of a supplier from Excel. It can add and change workers.'],
                    ],
                ],
                'report' => [
                    'label' => 'Manpower report',
                    'description' => 'Daily manpower report',
                    'actions' => [
                        'view' => ['description' => 'Open the Daily manpower report: who worked, by foreman, work area, category and trade.'],
                        'export' => ['description' => 'Download the report as Excel. The absent list is in it only with Absent list: View.'],
                    ],
                ],
                'absent' => [
                    'label' => 'Absent list',
                    'description' => 'Who was absent on a day',
                    'actions' => [
                        'view' => ['description' => 'Open Absent on the Daily manpower report. Brings Manpower report: View with it.', 'includes' => ['manpower.report.view']],
                        'confirm' => ['description' => 'For the head of a project: confirm who was absent on a day.'],
                    ],
                ],
                'timesheets' => [
                    'label' => 'Supplier timesheets',
                    'description' => 'Supplier timesheets next to our punches',
                    'actions' => [
                        'view' => ['description' => 'Open Timesheets: the hours of the suppliers next to our punches.'],
                        'import' => ['description' => 'Upload the timesheet of a supplier.'],
                        'settle' => ['description' => 'Settle a difference between a timesheet and our punches, with a reason.'],
                    ],
                ],
                'month' => [
                    'label' => 'Monthly record',
                    'description' => 'Man-days and hours of a month',
                    'actions' => [
                        'view' => ['description' => 'Open Monthly record: man-days and hours of a month.'],
                        'export' => ['description' => 'Download the final report of a confirmed month as Excel.'],
                        'confirm' => ['description' => 'For the head of a project: confirm a month. That closes it for changes.'],
                        'reopen' => ['description' => 'Open a confirmed month again, with a reason.'],
                    ],
                ],
            ],
        ],
        'org-chart' => [
            'label' => 'Organisation chart',
            // Can be granted per project: each site keeps its own chart.
            'features' => [
                'chart' => [
                    'label' => 'Chart',
                    'description' => 'Who works under whom on a project',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'Open the organisation chart of a project, with photos and who is on leave.'],
                        'edit' => ['description' => 'Put people on the chart, choose who they work under, move them or take them off.'],
                        'import' => ['description' => 'Fill the chart from Excel. It can add and move people.'],
                    ],
                ],
                'towers' => [
                    'label' => 'Project setup',
                    'description' => 'Packages, towers and departments of a project',
                    'needs' => ['employees.list.view'],
                    'actions' => [
                        'view' => ['description' => 'Open Project setup: the packages, towers and departments of a project, with how many people each has.'],
                        'add' => ['description' => 'Add a package, a tower or a department.'],
                        'edit' => ['description' => 'Change a package, a tower or a department, put a tower in a package, or set a package or a tower to Not in use.'],
                        'delete' => ['description' => 'Delete a package, a tower or a department that has nobody.'],
                    ],
                ],
                'candidates' => [
                    'label' => 'People of all projects',
                    'description' => 'Whom a vacant post can be given to',
                    'needs' => ['org-chart.chart.edit'],
                    'actions' => [
                        'view' => [
                            'description' => 'When giving a vacant post to somebody: see the people of the whole company with that designation, with their project and their post now, and put one of them in the post.',
                            'sensitive' => true,
                            'when_off' => 'Only people of the project itself are offered for a vacant post.',
                        ],
                    ],
                ],
                'requirement' => [
                    'label' => 'Staff requirement',
                    'description' => 'How many posts of each designation a project needs',
                    'needs' => ['org-chart.chart.view'],
                    'actions' => [
                        'view' => ['description' => 'Open Staff requirement: how many posts of each designation the project has, filled and vacant.'],
                        'edit' => ['description' => 'Type how many posts the project needs. Saving adds the vacant posts to the chart, or takes vacant posts away.'],
                    ],
                ],
                'designations' => [
                    'label' => 'Standard structure',
                    'description' => 'Which designations the charts show, and under which designation each one normally works',
                    'needs' => ['org-chart.chart.view'],
                    'company_wide_only' => true,
                    'actions' => [
                        'view' => ['description' => 'Open Standard structure: which designations the charts show, and under which designation each one normally works.'],
                        'edit' => ['description' => 'Show or hide a designation on the charts of all projects, and choose under which designation it normally works.'],
                    ],
                ],
            ],
        ],
        'admin' => [
            'label' => 'Administration',
            // Admin rights act on the whole system, so a project-level grant
            // of these permissions is ignored: only company-wide counts.
            'company_wide_only' => true,
            'features' => [
                'users' => [
                    'label' => 'Users',
                    'description' => 'User accounts and the roles they hold',
                    'actions' => [
                        'view' => ['description' => 'Open Users: every account with its roles.'],
                        'add' => ['description' => 'Add a user. Shows the first password once.'],
                        'edit' => ['description' => 'Change the name, email or designation of a user.'],
                        'status' => ['description' => 'Deactivate or reactivate a user.'],
                        'reset-password' => ['description' => 'Give a user a new one-time password. It is shown once.'],
                        'unlock' => ['description' => 'Unlock a user who typed a wrong password too often.'],
                        'assign' => ['description' => 'Grant, change or remove the roles of a user. Only roles whose permissions you hold yourself.', 'label' => 'Assign roles'],
                    ],
                ],
                'roles' => [
                    'label' => 'Roles',
                    'description' => 'Roles and what each may do',
                    'actions' => [
                        'view' => ['description' => 'Open Roles, see what each role may do, and use View as role.'],
                        'add' => ['description' => 'Create a role, clone one, or restore a deleted one.'],
                        'edit' => ['description' => 'Change a role and its permissions, deactivate or reactivate it.'],
                        'delete' => ['description' => 'Delete a role that nobody holds.'],
                    ],
                ],
                'projects' => [
                    'label' => 'Projects',
                    'description' => 'Projects and departments',
                    'actions' => [
                        'view' => ['description' => 'Open Projects: every project and department.'],
                        'add' => ['description' => 'Add a project or department.'],
                        'edit' => ['description' => 'Change a project or department, or close it.'],
                    ],
                ],
                'settings' => [
                    'label' => 'Settings',
                    'description' => 'App settings',
                    'actions' => [
                        'view' => ['description' => 'Open Settings and see the values.'],
                        'edit' => ['description' => 'Change the settings. Also opens the API documentation.'],
                    ],
                ],
                'alert-rules' => [
                    'label' => 'Alert rules',
                    'description' => 'Who gets which alert',
                    'actions' => [
                        'view' => ['description' => 'See the alert rules on Settings, and who would get an alert today.'],
                        'add' => ['description' => 'Add an alert rule.'],
                        'edit' => ['description' => 'Change an alert rule, or switch it on or off.'],
                        'delete' => ['description' => 'Delete an alert rule.'],
                    ],
                ],
                'menu' => [
                    'label' => 'Sidebar menu',
                    'description' => 'Links of the left menu',
                    'actions' => [
                        'view' => ['description' => 'Open Menu: the links of the left menu.'],
                        'add' => ['description' => 'Add a link or section, or restore a deleted one.'],
                        'edit' => ['description' => 'Change, hide or move a link or section.'],
                        'delete' => ['description' => 'Delete a link or section.'],
                    ],
                ],
                'audit' => [
                    'label' => 'Audit log',
                    'description' => 'Who changed or viewed what',
                    'actions' => [
                        'view' => ['description' => 'See who changed or viewed what.'],
                    ],
                ],
                'erp' => [
                    'label' => 'ERP sync',
                    'description' => 'Employee sync from the ERP',
                    'actions' => [
                        'view' => ['description' => 'Open ERP sync: the runs and their problems.'],
                        'export' => ['description' => 'Download the problems of a run as Excel.'],
                        'sync' => ['description' => 'Start a sync now.'],
                    ],
                ],
            ],
        ],
    ],

];
