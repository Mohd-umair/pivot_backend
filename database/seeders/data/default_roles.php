<?php

declare(strict_types=1);

/*
| Starting roles from the Build Plan matrix. Seeded ONCE (skipped if a role
| with the same name exists); afterwards they are ordinary roles edited in
| the Admin UI. The system role is the only one code treats specially, and
| it is identified by is_system, never by name.
|
| HSE Manager "medical: summary only" from the plan is medical.summary:
| fitness results and dates, never notes, diseases or files.
*/

return [
    [
        'name' => 'Super Admin',
        'description' => 'IT. Full access to everything, including users, roles and settings.',
        'colour' => '#0B2A4A',
        'is_system' => true,
        'permissions' => '*',
    ],
    [
        'name' => 'HO Database Manager',
        'description' => 'HSE Head Office. Edits and verifies all data and sees all alerts.',
        'colour' => '#1A4F8B',
        'permissions' => [
            'employees.view', 'hr.edit', 'sensitive.view', 'hse.edit', 'medical.view', 'medical.edit',
            'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan', 'import.run', 'reports.export', 'audit.view',
        ],
    ],
    [
        'name' => 'HR',
        'description' => 'Maintains the HR part: personal, emergency and location data.',
        'colour' => '#5E35B1',
        'permissions' => ['employees.view', 'hr.edit', 'sensitive.view', 'import.run'],
    ],
    [
        'name' => 'HSE Admin',
        'description' => 'Project HSE: induction, training, violations, incidents and helmet QR. Sees the PPE given to a worker.',
        'colour' => '#F5A400',
        'permissions' => ['employees.view', 'sensitive.view', 'hse.edit', 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan'],
    ],
    [
        'name' => 'HSE Manager',
        'description' => 'Approves the HSE part and sees project alerts.',
        'colour' => '#E65100',
        'permissions' => ['employees.view', 'sensitive.view', 'hse.edit', 'medical.summary', 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan', 'reports.export'],
    ],
    [
        'name' => 'PPE Officer',
        'description' => 'Site storekeeper: gives PPE to workers and sees their PPE history.',
        'colour' => '#00897B',
        'permissions' => ['employees.view', 'ppe.issue', 'qr.tags.scan'],
    ],
    [
        'name' => 'PPE Store Keeper',
        'description' => 'Central store: sends PPE to projects, keeps the PPE item list and sees every project\'s stock.',
        'colour' => '#6D4C41',
        'permissions' => ['employees.view', 'ppe.allot', 'ppe.settings'],
    ],
    [
        'name' => 'Nurse',
        'description' => 'Male Nurse / Medical: maintains the Medical part.',
        'colour' => '#1E8E3E',
        'permissions' => ['employees.view', 'medical.view', 'medical.edit', 'qr.tags.scan'],
    ],
    [
        'name' => 'Viewer',
        'description' => 'Read-only; sees the emergency card when scanning a helmet.',
        'colour' => '#80868B',
        'permissions' => ['employees.view', 'qr.tags.scan'],
    ],
];
