<?php

declare(strict_types=1);

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelReached;
use App\Domain\Customer\CustomerId;
use App\Domain\Shared\DomainEvents;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Shared\LaravelDomainEvents;
use Illuminate\Support\Facades\Event;

it('publishes a domain event through Laravel\'s dispatcher, as the object itself', function (): void {
    Event::fake();
    $event = new LevelReached(
        new CustomerId(1),
        new CompanyId(1),
        new Level(Name::from('Gold'), 10, CashbackRate::fromBasisPoints(500)),
        new DateTimeImmutable('2026-12-05 12:00'),
    );
    $events = app(DomainEvents::class);

    $events->publish($event);

    expect($events)->toBeInstanceOf(LaravelDomainEvents::class);
    Event::assertDispatched(LevelReached::class, static fn (LevelReached $dispatched): bool => $dispatched === $event);
});
