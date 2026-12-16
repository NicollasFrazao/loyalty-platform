<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

/**
 * The values of a purchase a staff member types, named as the form names them.
 */
enum PurchaseField: string
{
    case Reference = 'reference';
    case Amount = 'amount';
}
