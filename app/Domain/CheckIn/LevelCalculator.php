<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

use DateTimeImmutable;

/**
 * The domain service that computes a customer's level from their standing and the company's
 * thresholds.
 *
 * The level is never stored: it is computed again every time the standing changes, so it always
 * follows the thresholds the company has now.
 */
final readonly class LevelCalculator
{
    /**
     * Finds the highest level whose threshold the standing meets; null when it meets none.
     */
    public function levelOf(Levels $levels, Standing $standing): ?Level
    {
        $measure = $standing->measuredBy($levels->basis);
        $reached = null;

        foreach ($levels->all() as $level) {
            if ($level->threshold > $measure) {
                break;
            }

            $reached = $level;
        }

        return $reached;
    }

    /**
     * Returns the cashback the standing earns: its level's, or none below every level.
     */
    public function cashbackOf(Levels $levels, Standing $standing): CashbackRate
    {
        return $this->levelOf($levels, $standing)->cashback ?? CashbackRate::none();
    }

    /**
     * Returns the event of the customer climbing to a higher level between the two standings; null
     * when the level stayed the same.
     */
    public function climb(Levels $levels, Standing $before, Standing $after, DateTimeImmutable $at): ?LevelReached
    {
        $from = $this->levelOf($levels, $before);
        $to = $this->levelOf($levels, $after);

        if (! $to instanceof Level) {
            return null;
        }

        if (
            $from instanceof Level
            && $to->threshold <= $from->threshold
        ) {
            return null;
        }

        return new LevelReached($after->customer, $after->company, $to, $at);
    }
}
