<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Domain\Shared\Identifier;

/**
 * The stored key a ledger entry is found by.
 */
final readonly class WalletEntryId extends Identifier {}
