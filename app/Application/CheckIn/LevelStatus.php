<?php

declare(strict_types=1);

namespace App\Application\CheckIn;

use App\Domain\CheckIn\CashbackRate;
use App\Domain\CheckIn\Level;
use App\Domain\CheckIn\LevelBasis;
use App\Domain\CheckIn\Standing;

/**
 * The position of a customer at a company: their progress, what the company's thresholds count,
 * their level and the cashback it sets.
 */
final readonly class LevelStatus
{
    /**
     * Takes the progress, the basis the thresholds count, the level (null below every level) and
     * its cashback.
     */
    public function __construct(
        public Standing $standing,
        public LevelBasis $basis,
        public ?Level $level,
        public CashbackRate $cashback,
    ) {}
}
