<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use DateTimeImmutable;

/**
 * The source of the time, so the use cases that depend on it can be tested at any moment (port).
 */
interface Clock
{
    /**
     * Returns the current moment.
     */
    public function now(): DateTimeImmutable;
}
