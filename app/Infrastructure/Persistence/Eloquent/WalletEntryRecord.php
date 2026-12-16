<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * A row of `wallet_entries`: one movement of a wallet, written once and then never updated or
 * deleted; the model refuses both.
 *
 * @property int $id
 * @property int $wallet_id
 * @property int $company_id
 * @property string $kind
 * @property int $amount_cents
 * @property string|null $purchase_reference
 * @property int|null $purchase_cents
 * @property CarbonImmutable $recorded_at
 */
#[Unguarded]
#[Table('wallet_entries', timestamps: false)]
final class WalletEntryRecord extends Model
{
    /**
     * Refuses to update or delete a stored entry: a correction is a new entry.
     */
    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('A ledger entry is never updated; append a new one.'));
        self::deleting(static fn (): never => throw new LogicException('A ledger entry is never deleted; append a new one.'));
    }

    /**
     * Casts the numbers and the moment.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'wallet_id' => 'integer',
            'company_id' => 'integer',
            'amount_cents' => 'integer',
            'purchase_cents' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }
}
