<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Tenancy\CompanyId;

/**
 * One page of the companies a customer follows, in the order they followed them, and where the
 * next page starts.
 */
final readonly class FollowedPage
{
    /**
     * Takes the companies of the page and where the next one starts.
     *
     * @param  list<CompanyId>  $companies  The companies of the page.
     * @param  FollowingCursor|null  $next  Where the next page starts; null on the last page.
     */
    public function __construct(
        public array $companies,
        public ?FollowingCursor $next,
    ) {}

    /**
     * Builds the page of the first positions, from positions read one past the size of the page:
     * when that extra one is there, the page is not the last, and the next one starts after its
     * last company.
     *
     * @param  list<FollowingCursor>  $positions  The positions after the cursor, in order, at most
     *                                            one more than the page holds.
     * @param  int  $limit  How many companies the page holds, at least 1.
     */
    public static function cut(array $positions, int $limit): self
    {
        $kept = array_slice($positions, 0, $limit);
        $hasMore = count($positions) > count($kept);

        return new self(
            array_map(static fn (FollowingCursor $position): CompanyId => $position->company, $kept),
            $hasMore && $kept !== [] ? $kept[array_key_last($kept)] : null,
        );
    }
}
