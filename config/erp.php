<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| ERP employee sync (AXOLON, read-only)
|--------------------------------------------------------------------------
| The ERP is the master for the employee fields it sends ("ERP wins"): those
| are overwritten in the app on every sync. An EMPTY value in the ERP never
| wipes a value here. Fields the ERP does not send (blood group, emergency
| contact, visa, insurance, inductions, medical...) belong to the app only.
|
| Everything here comes from .env or is plain data you can change without
| touching code: view names, which ERP column feeds which field, and what the
| ERP's status / contract / nationality words mean.
|
| See what an ERP column holds:  php artisan erp:check --values=dbo.HSE_EMP_MASTER.EmployeeStatus
| Try a sync without saving:     php artisan erp:sync --dry-run
*/

return [
    // Scheduled sync on/off. "Sync now" and `php artisan erp:sync` work either way.
    'enabled' => (bool) env('ERP_SYNC_ENABLED', false),

    // Minutes between scheduled syncs (1-1440).
    'every_minutes' => max(1, min(1440, (int) env('ERP_SYNC_EVERY_MINUTES', 30))),

    // Company the ERP employees belong to (companies.code).
    'company_code' => env('ERP_SYNC_COMPANY_CODE', 'PIVOT'),

    // Database connection in config/database.php (read-only login).
    'connection' => 'erp',

    // ERP rows read and saved per transaction.
    'chunk' => 500,

    // A run still "running" after this many minutes is treated as crashed.
    'stale_after_minutes' => 120,

    'employees' => [
        'view' => env('ERP_EMPLOYEES_VIEW', 'dbo.HSE_EMP_MASTER'),

        /*
        | App field => ERP column. Only these columns are ever selected, so
        | bank and salary columns in the view are never read. Remove a line
        | to stop syncing that field; change the column name to use another.
        */
        'columns' => [
            'employee_no' => 'EmployeeID',
            'full_name' => 'name',
            'status' => 'EmployeeStatus',
            'contract_type' => 'ContractType',
            'project_code' => 'LocationID',
            'project_name' => 'WorkLocationName',
            'position' => 'PositionName',
            'department' => 'DepartmentName',
            'nationality' => 'NationalityName',
            'date_of_birth' => 'BirthDate',
            'joining_date' => 'JoiningDate',
            'passport_no' => 'PASSPORTNUMBER',
            'passport_expiry' => 'PassportExpiry',
            'emirates_id_no' => 'EIDDocumentNumber',
        ],
    ],

    'transfers' => [
        // Used only for the date of a project change. Set to null to use the sync date.
        'view' => env('ERP_TRANSFERS_VIEW', 'dbo.HSE_EMP_TRANSFER'),
        'columns' => [
            'employee_no' => 'EmployeeID',
            'to_project_code' => 'TransferToLocation',
            'date' => 'TransactionDate',
            'order' => 'ActivityID',
        ],
    ],

    /*
    | ERP status word (any case) => app status: active, on_leave or left.
    | A word not listed here is reported on the ERP sync page and the
    | employee's status is left as it is. Check the words with:
    |   php artisan erp:check --values=dbo.HSE_EMP_MASTER.EmployeeStatus
    */
    'status_map' => [
        'active' => 'active',
        'working' => 'active',
        'on vacation' => 'on_leave',
        'vacation' => 'on_leave',
        'on leave' => 'on_leave',
        'leave' => 'on_leave',
        'nrl' => 'on_leave', // AXOLON "NRL" (not returned from leave): shown as on leave (person, 2026-12-22)
        'terminated' => 'left',
        'resigned' => 'left',
        'absconded' => 'left',
        'absconding' => 'left',
        'cancelled' => 'left',
        'canceled' => 'left',
        'inactive' => 'left',
        'left' => 'left',
    ],

    /*
    | ERP contract word => LABOUR or STAFF, for words the app does not know
    | already (it knows Labour, Labor, Worker and Staff).
    */
    'contract_map' => [],

    /*
    | ERP nationality text => country name or ISO code as in the app's
    | nationality list, for texts it does not match by itself, e.g.
    | 'indian' => 'IN'.
    */
    'nationality_map' => [],

    // Employees who are already "left" in the ERP and not in the app yet are not added.
    'add_new_left_employees' => (bool) env('ERP_SYNC_ADD_LEFT', false),

    /*
    | Employees whose project (work location) is empty in the ERP are added
    | without a project. Only company-wide users see them, and they are in no
    | project's lists or reports until the ERP gives a project; the next sync
    | then puts them on it. false = they are not added (reported instead).
    */
    'add_without_project' => (bool) env('ERP_SYNC_ADD_WITHOUT_PROJECT', true),

    // When the ERP marks someone as left, their helmet tag stops working too.
    'revoke_helmet_tag_on_left' => (bool) env('ERP_SYNC_REVOKE_TAG_ON_LEFT', true),

    // Projects, positions and departments the app does not have yet are created.
    'create_missing' => [
        'projects' => (bool) env('ERP_SYNC_CREATE_PROJECTS', true),
        'positions' => (bool) env('ERP_SYNC_CREATE_POSITIONS', true),
        'departments' => (bool) env('ERP_SYNC_CREATE_DEPARTMENTS', true),
    ],
];
