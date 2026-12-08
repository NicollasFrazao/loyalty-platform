<?php

declare(strict_types=1);

namespace App\Application\Customer;

use App\Domain\Tenancy\Company;

/**
 * One page of the companies a customer follows, and the position the next page starts at.
 */
final readonly class FollowedCompanies
{
    /**
     * Takes the companies of the page and the position of the next one.
     *
     * @param  list<Company>  $companies  The companies of the page, in the order they were followed.
     * @param  string|null  $next  The position of the next page, as {@see FollowCompanies::list()}
     *                             reads it back; null on the last page.
     */
    public function __construct(
        public array $companies,
        public ?string $next,
    ) {}
}
