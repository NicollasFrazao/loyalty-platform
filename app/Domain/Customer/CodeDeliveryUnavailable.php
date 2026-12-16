<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use App\Domain\Shared\DomainError;

/**
 * The error raised when the channel that delivers codes cannot be reached or fails, and says how
 * long to wait; the code was not sent and does not count against the phone's limit.
 */
final class CodeDeliveryUnavailable extends DomainError
{
    /**
     * Holds the wait; use {@see CodeDeliveryUnavailable::after()} to build one.
     *
     * @param  int  $retryAfter  Seconds to wait before asking again.
     */
    private function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Codes cannot be delivered right now; try again in a moment.');
    }

    /**
     * Builds the error, with the seconds to wait before asking again.
     */
    public static function after(int $retryAfter): self
    {
        return new self($retryAfter);
    }
}
