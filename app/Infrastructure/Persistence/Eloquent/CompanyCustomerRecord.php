<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of `company_customers`: a customer who follows a company.
 *
 * @property int $id
 * @property int $company_id
 * @property int $customer_id
 * @property CarbonImmutable $followed_at
 */
#[Unguarded]
#[Table('company_customers', timestamps: false)]
final class CompanyCustomerRecord extends Model
{
    /**
     * Casts the moment the customer followed the company.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['followed_at' => 'immutable_datetime'];
    }
}
