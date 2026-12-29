<?php

declare(strict_types=1);

/*
| Starting roles from the Build Plan matrix. Seeded ONCE (skipped if a role
| with the same name exists); afterwards they are ordinary roles edited in
| the Admin UI. The system role is the only one code treats specially, and
| it is identified by is_system, never by name.
|
| HSE Manager "medical: summary only" from the plan is medical.summary.view:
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
            'dashboard.overview.view',
            'employees.contacts.add', 'employees.contacts.edit', 'employees.contacts.delete',
            'employees.documents.add', 'employees.documents.edit', 'employees.documents.delete', 'employees.documents.reveal',
            'employees.list.add', 'employees.list.edit', 'employees.list.delete', 'employees.list.import', 'employees.list.export',
            'employees.transfers.add',
            'safety.certificates.add', 'safety.certificates.edit', 'safety.certificates.delete',
            'safety.compliance.export',
            'safety.incidents.add', 'safety.incidents.edit', 'safety.incidents.delete',
            'safety.inductions.add', 'safety.inductions.edit', 'safety.inductions.delete',
            'safety.violations.add', 'safety.violations.edit', 'safety.violations.delete',
            'safety.worker-ppe.view',
            'medical.diseases.add', 'medical.diseases.edit', 'medical.diseases.delete',
            'medical.register.edit',
            'medical.screenings.add', 'medical.screenings.edit', 'medical.screenings.delete',
            'medical.summary.view',
            'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan',
            'admin.audit.view',
        ],
    ],
    [
        'name' => 'HR',
        'description' => 'Maintains the HR part: personal, emergency and location data.',
        'colour' => '#5E35B1',
        'permissions' => [
            'dashboard.overview.view',
            'employees.contacts.add', 'employees.contacts.edit', 'employees.contacts.delete',
            'employees.documents.add', 'employees.documents.edit', 'employees.documents.delete', 'employees.documents.reveal',
            'employees.list.add', 'employees.list.edit', 'employees.list.delete', 'employees.list.import',
            'employees.transfers.add',
        ],
    ],
    [
        'name' => 'HSE Admin',
        'description' => 'Project HSE: induction, training, violations, incidents and helmet QR. Sees the PPE given to a worker.',
        'colour' => '#F5A400',
        'permissions' => [
            'dashboard.overview.view',
            'employees.contacts.view',
            'employees.documents.reveal',
            'employees.list.view',
            'employees.transfers.view',
            'safety.certificates.add', 'safety.certificates.edit', 'safety.certificates.delete',
            'safety.incidents.add', 'safety.incidents.edit', 'safety.incidents.delete',
            'safety.inductions.add', 'safety.inductions.edit', 'safety.inductions.delete',
            'safety.violations.add', 'safety.violations.edit', 'safety.violations.delete',
            'safety.worker-ppe.view',
            'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan',
        ],
    ],
    [
        'name' => 'HSE Manager',
        'description' => 'Approves the HSE part and sees project alerts.',
        'colour' => '#E65100',
        'permissions' => [
            'dashboard.overview.view',
            'employees.contacts.view',
            'employees.documents.reveal',
            'employees.list.export',
            'employees.transfers.view',
            'safety.certificates.add', 'safety.certificates.edit', 'safety.certificates.delete',
            'safety.compliance.export',
            'safety.incidents.add', 'safety.incidents.edit', 'safety.incidents.delete',
            'safety.inductions.add', 'safety.inductions.edit', 'safety.inductions.delete',
            'safety.violations.add', 'safety.violations.edit', 'safety.violations.delete',
            'safety.worker-ppe.view',
            'medical.summary.view',
            'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan',
        ],
    ],
    [
        'name' => 'PPE Officer',
        'description' => 'Site storekeeper: gives PPE to workers and sees their PPE history.',
        'colour' => '#00897B',
        'permissions' => [
            'dashboard.overview.view',
            'employees.contacts.view',
            'employees.documents.view',
            'employees.list.view',
            'employees.transfers.view',
            'qr.tags.scan',
            'ppe.given.view', 'ppe.given.export',
            'ppe.reports.view', 'ppe.reports.export',
            'ppe.subcontractors.view',
            'ppe.stock.view',
            'ppe.given.add', 'ppe.given.edit', 'ppe.given.delete', 'ppe.given.import',
            'ppe.subcontractors.add', 'ppe.subcontractors.edit', 'ppe.subcontractors.delete',
        ],
    ],
    [
        'name' => 'PPE Store Keeper',
        'description' => 'Central store: sends PPE to projects, keeps the PPE item list and sees every project\'s stock.',
        'colour' => '#6D4C41',
        'permissions' => [
            'dashboard.overview.view',
            'employees.contacts.view',
            'employees.documents.view',
            'employees.list.view',
            'employees.transfers.view',
            'ppe.given.view', 'ppe.given.export',
            'ppe.reports.view', 'ppe.reports.export',
            'ppe.subcontractors.view',
            'ppe.stock.view',
            'ppe.stock.add', 'ppe.stock.edit', 'ppe.stock.delete',
            'ppe.items.view', 'ppe.items.add', 'ppe.items.edit', 'ppe.items.delete', 'ppe.items.import',
            'ppe.reasons.view', 'ppe.reasons.add', 'ppe.reasons.edit', 'ppe.reasons.delete',
            'ppe.kits.view', 'ppe.kits.add', 'ppe.kits.edit', 'ppe.kits.delete',
        ],
    ],
    [
        'name' => 'Nurse',
        'description' => 'Male Nurse / Medical: maintains the Medical part.',
        'colour' => '#1E8E3E',
        'permissions' => [
            'dashboard.overview.view',
            'employees.contacts.view',
            'employees.documents.view',
            'employees.list.view',
            'employees.transfers.view',
            'medical.diseases.add', 'medical.diseases.edit', 'medical.diseases.delete',
            'medical.register.edit',
            'medical.screenings.add', 'medical.screenings.edit', 'medical.screenings.delete',
            'medical.summary.view',
            'qr.tags.scan',
        ],
    ],
    [
        'name' => 'Viewer',
        'description' => 'Read-only; sees the emergency card when scanning a helmet.',
        'colour' => '#80868B',
        'permissions' => [
            'dashboard.overview.view',
            'employees.contacts.view',
            'employees.documents.view',
            'employees.list.view',
            'employees.transfers.view',
            'qr.tags.scan',
        ],
    ],
];
