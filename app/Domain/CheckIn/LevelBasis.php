<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * The quantity a company's level thresholds count: confirmed check-ins, or cents spent.
 */
enum LevelBasis: string
{
    case CheckIns = 'check_ins';
    case Spend = 'spend';
}
