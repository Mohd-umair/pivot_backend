<?php

declare(strict_types=1);

use App\Enums\ComplianceStatus;
use App\Services\Security\HmacBlindIndexer;
use Carbon\CarbonImmutable;

$today = CarbonImmutable::parse('2026-12-15');

it('classifies due dates around the due-soon boundary', function (?string $due, ComplianceStatus $expected) use ($today) {
    expect(ComplianceStatus::fromDueDate($due ? CarbonImmutable::parse($due) : null, $today, 30))->toBe($expected);
})->with([
    'no date' => [null, ComplianceStatus::Missing],
    'yesterday' => ['2026-12-14', ComplianceStatus::Overdue],
    'today' => ['2026-12-15', ComplianceStatus::DueSoon],
    'day 29' => ['2027-01-13', ComplianceStatus::DueSoon],
    'day 30' => ['2027-01-14', ComplianceStatus::DueSoon],
    'day 31' => ['2027-01-15', ComplianceStatus::Valid],
]);

it('ignores the time of day', function () use ($today) {
    expect(ComplianceStatus::fromDueDate(CarbonImmutable::parse('2026-12-15 00:00'), $today->setTime(23, 59), 30))
        ->toBe(ComplianceStatus::DueSoon);
});

it('makes blind indexes keyed, scoped and format-insensitive', function () {
    $a = new HmacBlindIndexer(str_repeat('a', 32));
    $b = new HmacBlindIndexer(str_repeat('b', 32));

    expect($a->hash('passport', 'n 123-456'))->toBe($a->hash('passport', 'N123456'))
        ->and($a->hash('passport', 'N123456'))->not->toBe($a->hash('emirates_id', 'N123456'))
        ->and($a->hash('passport', 'N123456'))->not->toBe($b->hash('passport', 'N123456'))
        ->and($a->hash('passport', 'N123456'))->not->toBe(hash('sha256', 'N123456'));
});

it('refuses a short blind index key', function () {
    new HmacBlindIndexer('too-short');
})->throws(InvalidArgumentException::class);
