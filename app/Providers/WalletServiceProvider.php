<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Wallet\WalletLedger;
use App\Infrastructure\Persistence\EloquentWalletLedger;
use Illuminate\Support\ServiceProvider;

/**
 * The composition root of the wallet, which binds its ledger so the use cases of
 * `App\Application\Wallet` resolve from the container.
 */
final class WalletServiceProvider extends ServiceProvider
{
    /**
     * Binds the ledger.
     */
    public function register(): void
    {
        $this->app->bind(WalletLedger::class, static fn (): WalletLedger => new EloquentWalletLedger);
    }
}
