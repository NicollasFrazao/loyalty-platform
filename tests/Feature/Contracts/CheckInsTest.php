<?php

declare(strict_types=1);

use App\Domain\CheckIn\CheckIn;
use App\Domain\CheckIn\CheckInId;
use App\Domain\CheckIn\CheckInNotFound;
use App\Domain\CheckIn\CheckIns;
use App\Domain\CheckIn\CheckInStatus;
use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\Visit;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\EloquentCheckIns;
use App\Infrastructure\Persistence\EloquentCustomerRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CheckIn\InMemoryCheckIns;

uses(RefreshDatabase::class);

/*
 * The contract every CheckIns keeps, given companies 1 and 2 and two customers. The in-memory
 * adapter is the reference; the Eloquent adapter runs it on MySQL.
 */
dataset('check-ins', [
    'in memory' => fn (): array => [new InMemoryCheckIns, new CustomerId(1), new CustomerId(2)],
    'eloquent' => function (): array {
        foreach ([1, 2] as $company) {
            CompanyRecord::factory()->create(['id' => $company]);
        }

        $customers = new EloquentCustomerRepository;
        $now = new DateTimeImmutable;

        return [
            new EloquentCheckIns,
            $customers->register(PhoneNumber::from('+5511912345678'), $now),
            $customers->register(PhoneNumber::from('+5521987654321'), $now),
        ];
    },
]);

/**
 * Builds the visit of the customer to the company, some minutes after noon of 2026-11-25.
 *
 * @throws InvalidIdentifier when the company id is not positive.
 */
function storedVisit(CustomerId $customer, int $company, int $minutes, ?Coordinates $location = null): Visit
{
    return new Visit($customer, new CompanyId($company), new DateTimeImmutable("2026-11-25 12:00:00 +{$minutes} minutes"), $location);
}

it('keeps a check-in as it was added, and gives it only to its company', function (CheckIns $checkIns, CustomerId $me): void {
    $first = $checkIns->add(storedVisit($me, 1, 0, new Coordinates(-23.5616, -46.6559)), CheckInStatus::Confirmed);
    $second = $checkIns->add(storedVisit($me, 1, 5), CheckInStatus::Pending);

    expect($first->id)->not->toEqual($second->id)
        ->and($first->visit->location)->toEqual(new Coordinates(-23.5616, -46.6559))
        ->and($checkIns->get(new CompanyId(1), $first->id))->toEqual($first)
        ->and($checkIns->get(new CompanyId(1), $second->id))->toEqual($second)
        ->and(static fn (): CheckIn => $checkIns->get(new CompanyId(2), $first->id))->toThrow(CheckInNotFound::class)
        ->and(static fn (): CheckIn => $checkIns->get(new CompanyId(1), new CheckInId($second->id->value + 1000)))->toThrow(CheckInNotFound::class);
})->with('check-ins');

it('finds the latest check-in of the pair that was not rejected', function (CheckIns $checkIns, CustomerId $me, CustomerId $other): void {
    expect($checkIns->latest($me, new CompanyId(1)))->toBeNull();

    $old = $checkIns->add(storedVisit($me, 1, 0), CheckInStatus::Confirmed);
    $new = $checkIns->add(storedVisit($me, 1, 30), CheckInStatus::Pending);
    $checkIns->add(storedVisit($me, 2, 60), CheckInStatus::Confirmed);
    $checkIns->add(storedVisit($other, 1, 60), CheckInStatus::Confirmed);

    expect($checkIns->latest($me, new CompanyId(1)))->toEqual($new);

    $checkIns->save($new->reject());

    expect($checkIns->latest($me, new CompanyId(1)))->toEqual($old)
        ->and($checkIns->get(new CompanyId(1), $new->id)->status)->toBe(CheckInStatus::Rejected);
})->with('check-ins');

it('lists the company\'s pending check-ins, oldest first, until they are answered', function (CheckIns $checkIns, CustomerId $me, CustomerId $other): void {
    $earlier = $checkIns->add(storedVisit($other, 1, 10), CheckInStatus::Pending);
    $later = $checkIns->add(storedVisit($me, 1, 30), CheckInStatus::Pending);
    $checkIns->add(storedVisit($me, 1, 40), CheckInStatus::Confirmed);
    $checkIns->add(storedVisit($me, 2, 50), CheckInStatus::Pending);

    expect($checkIns->pending(new CompanyId(1)))->toEqual([$earlier, $later]);

    $checkIns->save($earlier->confirm());

    expect($checkIns->pending(new CompanyId(1)))->toEqual([$later])
        ->and($checkIns->get(new CompanyId(1), $earlier->id)->status)->toBe(CheckInStatus::Confirmed);
})->with('check-ins');

it('refuses a stored check-in whose status no code writes', function (): void {
    $company = CompanyRecord::factory()->create();
    $customer = (new EloquentCustomerRepository)->register(PhoneNumber::from('+5511912345678'), new DateTimeImmutable);
    $checkIn = (new EloquentCheckIns)->add(storedVisit($customer, $company->id, 0), CheckInStatus::Confirmed);
    DB::table('check_ins')->update(['status' => 'lost']);

    (new EloquentCheckIns)->get(new CompanyId($company->id), $checkIn->id);
})->throws(UnexpectedValueException::class, 'holds a value no code writes');
