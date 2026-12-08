<?php

declare(strict_types=1);

namespace Tests\Support\Customer;

use App\Domain\Customer\CustomerId;
use App\Domain\Customer\FollowedPage;
use App\Domain\Customer\Following;
use App\Domain\Customer\FollowingCursor;
use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;
use DateTimeImmutable;

/**
 * An in-memory record of who follows which company, with the moment each followed.
 */
final class InMemoryFollowing implements Following
{
    /**
     * The pairs, in the order they were made.
     *
     * @var list<array{customer: int, company: int, at: DateTimeImmutable}>
     */
    private array $pairs = [];

    /**
     * Adds the pair, unless it is there.
     */
    public function follow(CustomerId $customer, CompanyId $company, DateTimeImmutable $at): void
    {
        if ($this->follows($customer, $company)) {
            return;
        }

        $this->pairs[] = ['customer' => $customer->value, 'company' => $company->value, 'at' => $at];
    }

    /**
     * Drops the pair.
     */
    public function unfollow(CustomerId $customer, CompanyId $company): void
    {
        $this->pairs = array_values(array_filter(
            $this->pairs,
            static fn (array $pair): bool => $pair['customer'] !== $customer->value || $pair['company'] !== $company->value,
        ));
    }

    /**
     * Lists a page of the companies of the customer, by when they were followed, then by company
     * id.
     *
     * @throws InvalidIdentifier when a kept company id is not positive, which none is.
     */
    public function companiesOf(CustomerId $customer, int $limit, ?FollowingCursor $after): FollowedPage
    {
        $positions = [];

        foreach ($this->pairs as $pair) {
            if ($pair['customer'] !== $customer->value) {
                continue;
            }

            $positions[] = new FollowingCursor($pair['at'], new CompanyId($pair['company']));
        }

        usort($positions, static fn (FollowingCursor $one, FollowingCursor $other): int => $one->isAfter($other) ? 1 : -1);

        if ($after instanceof FollowingCursor) {
            $positions = array_values(array_filter($positions, static fn (FollowingCursor $position): bool => $position->isAfter($after)));
        }

        return FollowedPage::cut(array_slice($positions, 0, $limit + 1), $limit);
    }

    /**
     * Tells whether the pair is there.
     */
    public function follows(CustomerId $customer, CompanyId $company): bool
    {
        return array_any(
            $this->pairs,
            static fn (array $pair): bool => $pair['customer'] === $customer->value && $pair['company'] === $company->value,
        );
    }

    /**
     * Drops every pair of the customer.
     */
    public function forget(CustomerId $customer): void
    {
        $this->pairs = array_values(array_filter($this->pairs, static fn (array $pair): bool => $pair['customer'] !== $customer->value));
    }
}
