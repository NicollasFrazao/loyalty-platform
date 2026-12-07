<?php

declare(strict_types=1);

use App\Http\Support\OpaqueCursor;

it('encodes a position as base64url without padding, and decodes it back', function (): void {
    $cursor = OpaqueCursor::encode('1795608000.250000:7');

    expect($cursor)->toMatch('/^[A-Za-z0-9_-]+$/')
        ->and(OpaqueCursor::decode($cursor))->toBe('1795608000.250000:7')
        ->and(OpaqueCursor::encode("\xfb\xff"))->toBe('-_8');
});

it('decodes nothing from a text that is not base64url', function (string $cursor): void {
    expect(OpaqueCursor::decode($cursor))->toBeNull();
})->with(['', 'a+b', 'a/b', 'abc=', 'a b', 'a', "YWJj\n"]);
