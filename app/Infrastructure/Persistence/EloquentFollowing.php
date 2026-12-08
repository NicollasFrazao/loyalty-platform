<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Customer\CustomerId;
use App\Domain\Customer\FollowedPage;
use App\Domain\Customer\Following;
use App\Domain\Customer\FollowingCursor;
use App\Domain\Tenancy\CompanyId;
use App\Infrastructure\Persistence\Eloquent\CompanyCustomerRecord;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;

/**
 * The record of who follows which company, kept in `company_customers`.
 */
final readonly class EloquentFollowing implements Following
{
    /**
     * Records the pair, unless it is there already.
     */
    public function follow(CustomerId $customer, CompanyId $company, DateTimeImmutable $at): void
    {
        CompanyCustomerRecord::query()->insertOrIgnore([
            'company_id' => $company->value,
            'customer_id' => $customer->value,
            'followed_at' => $at,
        ]);
    }

    /**
     * Deletes the pair.
     */
    public function unfollow(CustomerId $customer, CompanyId $company): void
    {
        CompanyCustomerRecord::query()->where('customer_id', $customer->value)->where('company_id', $company->value)->delete();
    }

    /**
     * Reads a page of the customer's companies by keyset over (`followed_at`, `company_id`): it
     * reads one row past the page to know whether another page follows.
     */
    public function companiesOf(CustomerId $customer, int $limit, ?FollowingCursor $after): FollowedPage
    {
        $query = CompanyCustomerRecord::query()->where('customer_id', $customer->value);

        if ($after instanceof FollowingCursor) {
            $this->startAfter($query, $after);
        }

        $positions = $query
            ->orderBy('followed_at')
            ->orderBy('company_id')
            ->limit($limit + 1)
            ->get(['company_id', 'followed_at'])
            ->map(static fn (CompanyCustomerRecord $row): FollowingCursor => new FollowingCursor(
                $row->followed_at->toDateTimeImmutable(),
                new CompanyId($row->company_id),
            ))
            ->all();

        return FollowedPage::cut(array_values($positions), $limit);
    }

    /**
     * Tells whether the pair is there.
     */
    public function follows(CustomerId $customer, CompanyId $company): bool
    {
        return CompanyCustomerRecord::query()->where('customer_id', $customer->value)->where('company_id', $company->value)->exists();
    }

    /**
     * Deletes every pair of the customer.
     */
    public function forget(CustomerId $customer): void
    {
        CompanyCustomerRecord::query()->where('customer_id', $customer->value)->delete();
    }

    /**
     * Keeps only the rows after the position.
     *
     * The moment is compared in the application's time zone, the one the column's values are
     * written in.
     *
     * @param  Builder<CompanyCustomerRecord>  $query  The customer's rows.
     */
    private function startAfter(Builder $query, FollowingCursor $after): void
    {
        $followedAt = $after->followedAt->setTimezone(new DateTimeZone(date_default_timezone_get()));

        $query->where(static function (Builder $later) use ($followedAt, $after): void {
            $later->where('followed_at', '>', $followedAt)->orWhere(static function (Builder $same) use ($followedAt, $after): void {
                $same->where('followed_at', $followedAt)->where('company_id', '>', $after->company->value);
            });
        });
    }
}
