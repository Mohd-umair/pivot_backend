<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Departments and projects in the project picker
|--------------------------------------------------------------------------
| The projects table holds every work location the ERP and the HR file send:
| building sites, but also Head Office, the CEO's office, Finance, stores and
| workshops. The picker lists them in two groups, Departments and Projects
| (App\Support\ProjectGroup). Everything not matched here is a project.
| A type chosen on Admin > Projects wins over all of this.
|
| After a change on the server run: php artisan config:cache
|
*/
return [

    // Codes listed here win over the name rules below (write them as the app
    // shows them; capitals do not matter).
    'department_codes' => [],
    'project_codes' => [],

    // Checked against the name, ignoring capitals. A code that is a project
    // number (P165, P172C) is always a project, whatever its name.
    'department_names' => [
        '/\b(department|dept\.?|office|workshop)$/iu', // "Stores Department", "CEO's office", "PMV Workshop"
        '/^(head office|ceo\b)/iu',
        '/^(finance|accounts|human resources|hr|it|information technology|procurement|administration|legal)$/iu',
        '/^(finance|business support|projects? control|operations management|business development|ims)\b.*\b(management|services|procurement|qhsse)$/iu',
        '/^(pmtn\W+)?maintenance$/iu',
    ],
];
