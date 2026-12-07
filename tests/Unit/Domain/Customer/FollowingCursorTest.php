<?php

declare(strict_types=1);

use App\Domain\Customer\FollowedPage;
use App\Domain\Customer\FollowingCursor;
use App\Domain\Customer\InvalidCursor;
use App\Domain\Tenancy\CompanyId;

it('writes a position as text and reads it back, to the microsecond', function (): void {
    $cursor = new FollowingCursor(new DateTimeImmutable('2026-11-25 12:00:00.250000 UTC'), new CompanyId(7));

    expect($cursor->position())->toBe('1795608000.250000:7')
        ->and(FollowingCursor::fromPosition($cursor->position()))->toEqual($cursor);
});

it('refuses a text that is not a position', function (string $position): void {
    expect(static fn (): FollowingCursor => FollowingCursor::fromPosition($position))
        ->toThrow(InvalidCursor::class, 'The cursor is not one this list gave.');
})->with([
    'empty' => '',
    'no company' => '1795608000.250000',
    'no microseconds' => '1795608000:7',
    'company zero' => '1795608000.250000:0',
    'company too large' => '1795608000.250000:9999999999999999999',
    'not a number' => 'abc.def:7',
    'trailing text' => '1795608000.250000:7 ',
    'trailing newline' => "1795608000.250000:7\n",
]);

it('orders positions by moment, then by company', function (): void {
    $noon = new DateTimeImmutable('2026-11-25 12:00:00');
    $first = new FollowingCursor($noon, new CompanyId(2));

    expect(new FollowingCursor($noon->modify('+1 second'), new CompanyId(1))->isAfter($first))->toBeTrue()
        ->and(new FollowingCursor($noon, new CompanyId(3))->isAfter($first))->toBeTrue()
        ->and(new FollowingCursor($noon, new CompanyId(1))->isAfter($first))->toBeFalse()
        ->and($first->isAfter($first))->toBeFalse();
});

it('cuts a page from positions read one past it', function (): void {
    $noon = new DateTimeImmutable('2026-11-25 12:00:00');
    $positions = [
        new FollowingCursor($noon, new CompanyId(1)),
        new FollowingCursor($noon, new CompanyId(2)),
        new FollowingCursor($noon, new CompanyId(3)),
    ];

    expect(FollowedPage::cut($positions, 2))->toEqual(new FollowedPage([new CompanyId(1), new CompanyId(2)], $positions[1]))
        ->and(FollowedPage::cut(array_slice($positions, 0, 2), 2))->toEqual(new FollowedPage([new CompanyId(1), new CompanyId(2)], null))
        ->and(FollowedPage::cut([], 2))->toEqual(new FollowedPage([], null));
});
