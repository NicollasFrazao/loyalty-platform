<?php

declare(strict_types=1);

use App\Domain\Customer\CodeDelivery;
use App\Domain\Customer\PhoneNumber;
use App\Infrastructure\Customer\LogOtpSender;
use Tests\Support\RecordingLogger;

it('writes the code and its expiry to the log, where the developer reads it', function (): void {
    $log = new RecordingLogger;

    new LogOtpSender($log)->send(
        PhoneNumber::from('+5511912345678'),
        '042137',
        new CodeDelivery('b5f1c0a2d3e4f5061728394a5b6c7d8e', new DateTimeImmutable('2026-11-25T12:05:00+00:00')),
    );

    expect($log->lines)->toBe([[
        'level' => 'info',
        'message' => 'One-time code for +5511912345678: 042137 (expires at 2026-11-25T12:05:00+00:00)',
        'context' => [],
    ]]);
});
