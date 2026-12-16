<?php

declare(strict_types=1);

namespace App\Http\Requests\BackOffice;

use App\Application\Wallet\PurchaseInput;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Customer\PhoneNumber;
use App\Domain\Shared\InvalidMoney;
use App\Domain\Shared\Money;
use App\Domain\Wallet\InvalidPurchase;
use App\Domain\Wallet\PurchaseReference;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The purchase form: the customer's phone, the company's reference for the purchase and the amount
 * paid, in currency units with up to two decimals ("12.5", "12.50").
 *
 * The company is the one in the URL, checked against the acting staff member's assignments; never a
 * field.
 */
final class PurchaseRequest extends FormRequest
{
    /**
     * The longest text the fields accept; the domain allows less.
     */
    private const int MAX_LENGTH = 255;

    /**
     * Cents in one unit of the currency.
     */
    private const int CENTS_PER_UNIT = 100;

    /**
     * Decimal places of an amount.
     */
    private const int DECIMALS = 2;

    /**
     * Returns the shape of the input.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:'.self::MAX_LENGTH],
            'reference' => ['required', 'string', 'max:'.self::MAX_LENGTH],
            // Up to 999,999,999.99, so the cents always fit an integer.
            'amount' => ['required', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
        ];
    }

    /**
     * Builds the input of the use case, with the amount in cents.
     *
     * @throws InvalidCustomerData when the phone is not an international mobile number.
     * @throws InvalidPurchase when the reference is malformed.
     * @throws InvalidMoney when the amount is negative, which the rules prevent.
     */
    public function toInput(): PurchaseInput
    {
        $amount = $this->string('amount');
        $units = (int) $amount->before('.')->toString();
        $fraction = $amount->contains('.') ? $amount->after('.')->toString() : '';

        return new PurchaseInput(
            PhoneNumber::from($this->string('phone')->toString()),
            PurchaseReference::from($this->string('reference')->toString()),
            Money::fromCents($units * self::CENTS_PER_UNIT + (int) str_pad($fraction, self::DECIMALS, '0')),
        );
    }
}
