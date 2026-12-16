<?php

declare(strict_types=1);

/*
| Starting lookup values. Certificate types come from the HR sheet's
| "selection lists"; validity_months stays NULL until HSE confirms it
| (open question in the Build Plan). The other lists are sensible starting
| values; all of them are edited in the Admin UI afterwards.
*/

return [
    'certificate_types' => [
        'Fire marshal', 'First Aider-Basic', 'First Aider-Advanced', 'Operator-Mobile Equipment',
        'Operator-Mobile Crane', 'Operator-Tower Crane', 'Operator-Machinery', 'Lifting Supervisor-LEEA Advanced',
        'Lifting Supervisor-LEEA basic', 'Lifting Supervisor- basic', 'Rigger', 'Banksman', 'Flagman', 'Electrician',
        'Working at Height', 'Confined spaces', 'Scaffolding erector', 'Scaffolding supervisor', 'Scaffolding inspector',
        'Security', 'Welding',
        // The Build Plan says 22 types but its seed list names these 21. Add the missing one in
        // Admin > Lookups once HSE confirms it (with each type's validity in months).
    ],

    // name => default warning level
    'violation_types' => [
        'No helmet / PPE not worn' => 'verbal',
        'Working at height without harness' => 'written',
        'Unsafe use of equipment' => 'written',
        'Entering a restricted area' => 'written',
        'Smoking in a non-smoking area' => 'verbal',
        'Horseplay' => 'verbal',
        'Bypassing a safety device' => 'final',
    ],

    'incident_types' => [
        'Near miss', 'First aid case', 'Medical treatment case', 'Lost time injury (LTI)',
        'Property damage', 'Fire', 'Environmental', 'Road traffic incident',
    ],

    'injury_types' => [
        'Cut / laceration', 'Fracture', 'Burn', 'Sprain / strain', 'Bruise / contusion',
        'Eye injury', 'Head injury', 'Crush injury', 'Heat illness', 'Electric shock',
    ],

    // name => category
    'disease_types' => [
        'Diabetes' => 'chronic',
        'Hypertension' => 'chronic',
        'Asthma' => 'chronic',
        'Epilepsy' => 'chronic',
        'Heart disease' => 'chronic',
        'Noise-induced hearing loss' => 'occupational',
        'Occupational dermatitis' => 'occupational',
        'Heat stress' => 'occupational',
        'Silicosis' => 'occupational',
        'Musculoskeletal disorder' => 'occupational',
    ],

    'ppe_items' => [
        'Safety helmet', 'Safety boots', 'Hi-vis vest', 'Gloves', 'Safety glasses',
        'Ear protection', 'Coverall', 'Full-body harness', 'Dust mask',
    ],
];
