<?php

declare(strict_types=1);

/*
| Starting PPE catalog, from the site register (PR-029-01-F02 "Data" sheet)
| and the ERP item codes. item => [validity_days, unit, variants[]]
| variant = [colour, size, category, erp_item_code]
*/

$shoes = [];
foreach ([40 => '036', 41 => '078', 42 => '079', 43 => '080', 44 => '081', 45 => '082'] as $size => $code) {
    $shoes[] = [null, (string) $size, 'labour', '010622010'.$code];
}
foreach ([40 => '072', 41 => '073', 42 => '074', 43 => '075', 44 => '076', 45 => '077'] as $size => $code) {
    $shoes[] = [null, (string) $size, 'staff', '010622010'.$code];
}
foreach ([40 => '057', 41 => '058', 42 => '059', 43 => '060', 44 => '061', 45 => '035'] as $size => $code) {
    $shoes[] = [null, (string) $size, 'engineer', '010622010'.$code];
}

$letters = ['S', 'M', 'L', 'XL', 'XXL', '3XL', '4XL'];
$coverall = fn (string $colour): array => array_map(fn (string $s): array => [$colour, $s, null, null], $letters);

return [
    'Safety helmet' => [null, 'NOS', [
        ['Yellow', null, 'labour', '010622010050'],
        ['White', null, null, null],
        ['Red', null, null, null],
        ['Blue', null, null, null],
        ['Green', null, null, null],
    ]],
    'Safety shoes' => [180, 'PAIR', $shoes],
    'Safety vest' => [180, 'NOS', [
        [null, null, 'labour', '010622010051'],
        [null, null, 'staff', '010622010053'],
        [null, null, 'engineer', '010622010052'],
    ]],
    'Coverall' => [180, 'NOS', [
        ...$coverall('Civil dark blue'),
        ...$coverall('Civil light blue'),
        ...$coverall('MEP light blue'),
        ...$coverall('MEP light green'),
        ...$coverall('PMV dark green'),
        ...$coverall('PMV light grey'),
        ...$coverall('Yellow'),
    ]],
    'Safety glasses' => [null, 'NOS', [
        ['Clear', null, 'labour', '010622010042'],
        ['Dark', null, 'labour', '010622010038'],
        ['Dark', null, 'staff', '010622010039'],
    ]],
    'Safety gloves' => [null, 'CTN', [[null, null, null, '010622010037']]],
    'Safety harness' => [null, 'NOS', []],
    'Dust mask' => [null, 'NOS', [[null, null, null, '010622010063']]],
    'Ear plugs' => [null, 'NOS', []],
    'Face shield' => [null, 'NOS', [[null, null, null, '010622010062']]],
    'Thermos 1 litre' => [null, 'NOS', []],
];