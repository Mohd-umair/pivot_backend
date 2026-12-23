<?php

declare(strict_types=1);

/*
| Application-specific configuration. env() is read ONLY here and in the
| other config files; application code uses config('induction.*').
*/

return [
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:4200'),

    // Base URL printed inside helmet QR codes: <qr_base_url>/<tag_code>
    'qr_base_url' => env('QR_BASE_URL', 'http://localhost:4200/s'),

    'timezone' => 'Asia/Dubai',

    'security' => [
        // Lock an account after this many failed logins in a row.
        'max_login_attempts' => (int) env('AUTH_MAX_LOGIN_ATTEMPTS', 5),
        'lockout_minutes' => (int) env('AUTH_LOCKOUT_MINUTES', 15),
        'password_min_length' => (int) env('AUTH_PASSWORD_MIN_LENGTH', 12),
        // Seconds the effective-permission cache lives (it is also busted on every change).
        'permission_cache_ttl' => (int) env('PERMISSION_CACHE_TTL', 3600),
        // Send HSTS only when served over HTTPS (staging / production).
        'hsts' => (bool) env('SECURITY_HSTS', false),
        // Reverse proxies / load balancers in front of PHP whose X-Forwarded-* headers are trusted
        // (comma-separated IPs or CIDRs, or * for any). Empty = none. Needed for IIS + ARR.
        'trusted_proxies' => env('TRUSTED_PROXIES', ''),
        // Key for blind indexes (HMAC-SHA256) over encrypted identity numbers. Keep it
        // separate from APP_KEY and never rotate it without re-indexing
        // (php artisan identity:reindex). Generate: php -r "echo base64_encode(random_bytes(32));"
        'blind_index_key' => env('BLIND_INDEX_KEY'),
    ],

    'rate_limits' => [
        'api_per_minute' => (int) env('RATE_LIMIT_API', 120),
        'login_per_minute' => (int) env('RATE_LIMIT_LOGIN', 5),
        'scan_per_minute' => (int) env('RATE_LIMIT_SCAN', 30),
        // Revealing an ID number: generous for real work, slow for scraping.
        'sensitive_per_minute' => (int) env('RATE_LIMIT_SENSITIVE', 30),
        'uploads_per_minute' => (int) env('RATE_LIMIT_UPLOADS', 10),
        // Excel exports read up to every employee: a few a minute is plenty.
        'exports_per_minute' => (int) env('RATE_LIMIT_EXPORTS', 6),
    ],

    // Daily compliance digests. WHAT is sent and to WHOM lives in alert_rules
    // (Admin > Settings); only the time and the size of a mail are set here.
    'alerts' => [
        'daily_at' => env('ALERTS_DAILY_AT', '07:00'), // Asia/Dubai
        'max_items_per_section' => (int) env('ALERTS_MAX_ITEMS_PER_SECTION', 50),
        // In-app alerts (the bell) older than this are deleted every night.
        'keep_in_app_days' => (int) env('ALERTS_KEEP_IN_APP_DAYS', 60),
    ],

    // The site form the PPE register's Excel file copies (header block).
    'ppe_register' => [
        'title' => 'Site PPE Register Summary',
        'document_no' => env('PPE_REGISTER_DOCUMENT_NO', 'PR-029-01-F02'),
        'issue_date' => env('PPE_REGISTER_ISSUE_DATE', '28-Sep-2020'),
        'revision' => env('PPE_REGISTER_REVISION', '3'),
    ],

    // Excel import of the HR list (sheet name and layout of the source file).
    'imports' => [
        'disk' => env('IMPORTS_DISK', 'local'), // private disk: never web-accessible
        'max_upload_kb' => (int) env('IMPORT_MAX_UPLOAD_KB', 20480),
        'chunk_size' => 2000, // every chunk reads the sheet again from the start
    ],

    // Attachments: photos, ID copies, certificates, health registers. A PRIVATE
    // disk (local or an S3-compatible bucket); files are only ever served
    // through the permission-checked, logged GET /api/v1/files/{id}.
    'files' => [
        'disk' => env('FILES_DISK', 'local'),
        'max_upload_kb' => (int) env('FILES_MAX_UPLOAD_KB', 5120),
        // Photos are re-encoded as JPEG no larger than this (strips metadata too).
        'photo_max_px' => (int) env('FILES_PHOTO_MAX_PX', 800),
    ],

    // First Super Admin, created by the seeder. Leave the password empty to
    // have the seeder generate a random one and print it once.
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'System Administrator'),
        'email' => env('SUPER_ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    // The settings an admin may edit, with their defaults (written to the
    // settings table by the seeder; the table is the source of truth afterwards)
    // and validation rules for the Admin > Settings screen.
    'default_settings' => [
        'refresher_months' => [
            'value' => 6,
            'label' => 'Refresher interval (months)',
            'description' => 'Months between inductions before a refresher is due. Applies to inductions recorded from now on.',
            'rules' => ['integer', 'min:1', 'max:36'],
        ],
        'due_soon_days' => [
            'value' => 30,
            'label' => 'Due-soon window (days)',
            'description' => 'Days before a due date that an item counts as "Due soon". Changes every status at once.',
            'rules' => ['integer', 'min:1', 'max:365'],
        ],
        'transfer_request_days' => [
            'value' => 2,
            'label' => 'Days at another site before a transfer request',
            'description' => 'A worker who punches at another site for this many days in a row gets a transfer request. Used from the next attendance update.',
            'rules' => ['integer', 'min:1', 'max:14'],
        ],
    ],
];
