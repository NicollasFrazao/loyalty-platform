<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\Standing;

/**
 * Where a customer stands at a company: their progress, their level and the cashback it sets.
 */
final readonly class LevelStatus
{
    /**
     * Describes it; the level is null below every level.
     */
    public function __construct(
        public Standing $standing,
        public ?Level $level,
        public CashbackRate $cashback,
    ) {}
}
