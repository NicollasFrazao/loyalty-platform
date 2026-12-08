<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Tenancy\CompanyId;
use DateTimeImmutable;

/**
 * The record of which companies each customer follows (port; implemented in Infrastructure).
 *
 * Following a company makes the customer one of its customers (`company_customers`).
 */
interface Following
{
    /**
     * Records that the customer follows the company; following again changes nothing.
     */
    public function follow(CustomerId $customer, CompanyId $company, DateTimeImmutable $at): void;

    /**
     * Stops the customer following the company; nothing happens when they did not.
     */
    public function unfollow(CustomerId $customer, CompanyId $company): void;

    /**
     * Lists a page of the companies the customer follows, in the order they followed them (two
     * companies followed in the same instant in the order of their ids).
     *
     * @param  int  $limit  How many companies the page holds at most, at least 1.
     * @param  FollowingCursor|null  $after  Where the page starts, as the previous page gave it;
     *                                       null for the first page.
     */
    public function companiesOf(CustomerId $customer, int $limit, ?FollowingCursor $after): FollowedPage;

    /**
     * Tells whether the customer follows the company.
     */
    public function follows(CustomerId $customer, CompanyId $company): bool;

    /**
     * Stops the customer following every company, when the account is deleted.
     */
    public function forget(CustomerId $customer): void;
}
