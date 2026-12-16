<?php

declare(strict_types=1);

namespace App\Domain\Customer;

use SensitiveParameter;

/**
 * A code just made: the digits to send to the phone, the hash to keep instead of them, and the
 * reference that names its challenge to the channel that delivers it.
 */
final readonly class IssuedCode
{
    /**
     * Pairs the code with its hash and its challenge's reference.
     *
     * @param  string  $reference  A random name of the challenge, which tells nothing of the code.
     */
    public function __construct(
        #[SensitiveParameter] public string $code,
        public string $hash,
        public string $reference,
    ) {}
}
