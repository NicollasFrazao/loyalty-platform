<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of `standings`: a customer's progress at a company.
 *
 * @property int $id
 * @property int $company_id
 * @property int $customer_id
 * @property int $check_ins
 * @property int $spent_cents
 */
#[Unguarded]
#[Table('standings', timestamps: false)]
final class StandingRecord extends Model
{
    /**
     * Casts the numbers.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'customer_id' => 'integer',
            'check_ins' => 'integer',
            'spent_cents' => 'integer',
        ];
    }
}
