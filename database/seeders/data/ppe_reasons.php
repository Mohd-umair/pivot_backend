<?php

declare(strict_types=1);

/*
| Why PPE is given, from the site register's Data sheet (form PR-029-01-F02).
| deducts = the worker pays for it (amount is set per reason in PPE reasons,
| or typed when giving the PPE).
*/
return [
    ['name' => 'First issue', 'deducts' => false],
    ['name' => 'First issue, no previous record', 'deducts' => true],
    ['name' => 'Replacement after normal use', 'deducts' => false],
    ['name' => 'Damaged, under warranty', 'deducts' => false],
    ['name' => 'Damaged', 'deducts' => true],
    ['name' => 'Missing', 'deducts' => true],
    ['name' => 'Issued to subcontractor', 'deducts' => true],
];
