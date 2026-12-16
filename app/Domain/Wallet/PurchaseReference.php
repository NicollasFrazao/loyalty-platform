<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

/**
 * The company's own name for a purchase (a receipt or an order number), unique at the company: the
 * key that keeps a purchase from being credited twice.
 *
 * It is 1 to 64 visible ASCII characters, without spaces, and case matters ("A1" is not "a1").
 */
final readonly class PurchaseReference
{
    /**
     * The longest reference, in characters.
     */
    public const int MAX_LENGTH = 64;

    /**
     * Holds a checked reference; use {@see PurchaseReference::from()} to build one.
     */
    private function __construct(public string $value) {}

    /**
     * Reads a reference as typed, without the spaces around it.
     *
     * @throws InvalidPurchase when it is empty, too long, or has a space or a character outside
     *                         visible ASCII.
     */
    public static function from(string $text): self
    {
        $reference = trim($text);

        if (preg_match('/^[\x21-\x7E]{1,'.self::MAX_LENGTH.'}$/', $reference) !== 1) {
            throw InvalidPurchase::of(
                PurchaseField::Reference,
                'not 1 to '.self::MAX_LENGTH.' visible ASCII characters without spaces',
            );
        }

        return new self($reference);
    }
}
