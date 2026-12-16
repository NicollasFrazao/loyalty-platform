<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of `wallets`: a customer's wallet at a company, the row its movements lock; it holds no
 * balance.
 *
 * @property int $id
 * @property int $company_id
 * @property int $customer_id
 */
#[Unguarded]
#[Table('wallets', timestamps: false)]
final class WalletRecord extends Model
{
    /**
     * Casts the ids.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'customer_id' => 'integer',
        ];
    }
}
