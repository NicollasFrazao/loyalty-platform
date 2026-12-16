<?php

declare(strict_types=1);

namespace App\Http\Controllers\BackOffice;

use App\Domain\CheckIn\CompanyNotFollowed;
use App\Domain\Customer\CustomerNotFound;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Shared\DomainError;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Tenancy\CompanySuspended;
use App\Domain\Tenancy\ModuleDisabled;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\PurchaseReferenceReused;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

/**
 * The translation of the refusals of a purchase into what the form shows: a company that is
 * suspended or has cashback off is forbidden (403); anything else wrong with what was typed is an
 * error on its field.
 */
final class PurchaseRefusal
{
    /**
     * Returns the error to throw for a domain error: its HTTP error or form error, or the error
     * itself when it has none.
     */
    public static function toHttp(DomainError $error): Throwable
    {
        return match (true) {
            $error instanceof CompanySuspended,
            $error instanceof ModuleDisabled => new AccessDeniedHttpException($error->getMessage(), $error),
            $error instanceof InvalidPurchase => self::on($error->field->value, "purchase_{$error->field->value}"),
            $error instanceof InvalidMoney => self::on('amount', 'purchase_amount'),
            $error instanceof InvalidCustomerData => self::on('phone', 'phone'),
            $error instanceof CustomerNotFound => self::on('phone', 'unknown_customer'),
            $error instanceof CompanyNotFollowed => self::on('phone', 'not_following'),
            $error instanceof PurchaseReferenceReused => self::on('reference', 'reference_reused'),
            default => $error,
        };
    }

    /**
     * The form error of the field, with the message of the key.
     */
    private static function on(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => __("back-office.errors.{$message}")]);
    }
}
