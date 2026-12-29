<?php

declare(strict_types=1);

use App\Support\Auth\EffectivePermissions;

it('treats company-wide grants as valid on every project', function () {
    $p = new EffectivePermissions(['employees.list.view'], [7 => ['safety.inductions.edit']]);

    expect($p->has('employees.list.view', 99))->toBeTrue()
        ->and($p->projectIdsWith('employees.list.view'))->toBeNull()
        ->and($p->projectIdsWith('safety.inductions.edit'))->toBe([7])
        ->and($p->has('safety.inductions.edit', 7))->toBeTrue()
        ->and($p->has('safety.inductions.edit', 8))->toBeFalse()
        ->and($p->hasCompanyWide('safety.inductions.edit'))->toBeFalse();
});

it('round-trips through its cache array form', function () {
    $p = new EffectivePermissions(['a'], [1 => ['b', 'c']], [1 => ['id' => 1, 'public_id' => 'X', 'code' => 'P1', 'name' => 'One']]);

    expect(EffectivePermissions::fromArray($p->toArray()))->toEqual($p)
        ->and($p->all())->toBe(['a', 'b', 'c']);
});

it('grants nothing by default', function () {
    expect(EffectivePermissions::none()->has('employees.list.view'))->toBeFalse()
        ->and(EffectivePermissions::none()->projectIdsWith('employees.list.view'))->toBe([]);
});
