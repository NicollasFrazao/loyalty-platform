<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\CompanyId;
use DateTimeImmutable;
use DateTimeZone;

/**
 * A position in the companies a customer follows: when they followed the company, and the company,
 * which orders two companies followed in the same instant.
 *
 * A page starts after it.
 */
final readonly class FollowingCursor
{
    /**
     * The text form of a position: the Unix time with microseconds, then the company id.
     */
    private const string POSITION = '/^(?<at>\d{1,12}\.\d{6}):(?<company>[1-9]\d{0,17})$/D';

    /**
     * Takes when the customer followed the company, and the company.
     */
    public function __construct(
        public DateTimeImmutable $followedAt,
        public CompanyId $company,
    ) {}

    /**
     * Reads the position its text form names.
     *
     * @throws InvalidCursor when the text is not the form {@see FollowingCursor::position()} writes.
     */
    public static function fromPosition(string $position): self
    {
        if (preg_match(self::POSITION, $position, $parts) !== 1) {
            throw InvalidCursor::unreadable();
        }

        $followedAt = DateTimeImmutable::createFromFormat('U.u', $parts['at'], new DateTimeZone('UTC'));

        if ($followedAt === false) {
            throw InvalidCursor::unreadable();
        }

        try {
            return new self($followedAt, new CompanyId((int) $parts['company']));
        } catch (InvalidIdentifier) {
            throw InvalidCursor::unreadable();
        }
    }

    /**
     * Writes the position as text, which {@see FollowingCursor::fromPosition()} reads back.
     */
    public function position(): string
    {
        return $this->followedAt->format('U.u').':'.$this->company->value;
    }

    /**
     * Tells whether this position comes after the other one in the order of the list.
     */
    public function isAfter(self $other): bool
    {
        $order = $this->followedAt <=> $other->followedAt;

        if ($order !== 0) {
            return $order > 0;
        }

        return $this->company->value > $other->company->value;
    }
}
