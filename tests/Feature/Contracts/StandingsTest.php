<?php

declare(strict_types=1);

use App\Domain\CheckIn\Standing;
use App\Domain\CheckIn\Standings;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Shared\Money;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\EloquentCustomerRepository;
use App\Infrastructure\Persistence\EloquentStandings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CheckIn\InMemoryStandings;

uses(RefreshDatabase::class);

/*
 * The contract every Standings keeps, given companies 1 and 2 and two customers. The in-memory
 * adapter is the reference; the Eloquent adapter runs it on MySQL.
 */
dataset('standings', [
    'in memory' => fn (): array => [new InMemoryStandings, new CustomerId(1), new CustomerId(2)],
    'eloquent' => function (): array {
        foreach ([1, 2] as $company) {
            CompanyRecord::factory()->create(['id' => $company]);
        }

        $customers = new EloquentCustomerRepository;
        $now = new DateTimeImmutable;

        return [
            new EloquentStandings,
            $customers->register(PhoneNumber::from('+5511912345678'), $now),
            $customers->register(PhoneNumber::from('+5521987654321'), $now),
        ];
    },
]);

it('starts every pair fresh', function (Standings $standings, CustomerId $me): void {
    expect($standings->of($me, new CompanyId(1)))->toEqual(Standing::fresh($me, new CompanyId(1)));
})->with('standings');

it('keeps each pair\'s progress, and replaces it on the next save', function (Standings $standings, CustomerId $me, CustomerId $other): void {
    $standings->save(Standing::fresh($me, new CompanyId(1))->afterCheckIn());
    $standings->save(Standing::fresh($other, new CompanyId(1))->afterSpending(Money::fromCents(1_500)));

    $standings->save($standings->of($me, new CompanyId(1))->afterCheckIn()->afterSpending(Money::fromCents(2_000)));

    expect($standings->of($me, new CompanyId(1)))->toEqual(new Standing($me, new CompanyId(1), 2, Money::fromCents(2_000)))
        ->and($standings->of($other, new CompanyId(1)))->toEqual(new Standing($other, new CompanyId(1), 0, Money::fromCents(1_500)))
        ->and($standings->of($me, new CompanyId(2)))->toEqual(Standing::fresh($me, new CompanyId(2)));
})->with('standings');

it('holds a pair without moving it: a fresh pair stays fresh and a saved one keeps its progress', function (Standings $standings, CustomerId $me): void {
    $standings->save(Standing::fresh($me, new CompanyId(1))->afterCheckIn());

    $standings->hold($me, new CompanyId(1));
    $standings->hold($me, new CompanyId(2));

    expect($standings->of($me, new CompanyId(1)))->toEqual(new Standing($me, new CompanyId(1), 1, Money::zero()))
        ->and($standings->of($me, new CompanyId(2)))->toEqual(Standing::fresh($me, new CompanyId(2)));
})->with('standings');
