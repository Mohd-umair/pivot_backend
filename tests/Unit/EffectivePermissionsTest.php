<?php

declare(strict_types=1);

use App\Support\Auth\EffectivePermissions;

it('treats company-wide grants as valid on every project', function () {
    $p = new EffectivePermissions(['employees.view'], [7 => ['hse.edit']]);

    expect($p->has('employees.view', 99))->toBeTrue()
        ->and($p->projectIdsWith('employees.view'))->toBeNull()
        ->and($p->projectIdsWith('hse.edit'))->toBe([7])
        ->and($p->has('hse.edit', 7))->toBeTrue()
        ->and($p->has('hse.edit', 8))->toBeFalse()
        ->and($p->hasCompanyWide('hse.edit'))->toBeFalse();
});

it('round-trips through its cache array form', function () {
    $p = new EffectivePermissions(['a'], [1 => ['b', 'c']], [1 => ['id' => 1, 'public_id' => 'X', 'code' => 'P1', 'name' => 'One']]);

    expect(EffectivePermissions::fromArray($p->toArray()))->toEqual($p)
        ->and($p->all())->toBe(['a', 'b', 'c']);
});

it('grants nothing by default', function () {
    expect(EffectivePermissions::none()->has('employees.view'))->toBeFalse()
        ->and(EffectivePermissions::none()->projectIdsWith('employees.view'))->toBe([]);
});
