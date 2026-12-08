<?php

declare(strict_types=1);

namespace App\Domain\CheckIn;

/**
 * A company's levels, from the lowest threshold to the highest, all counted on one basis.
 */
final readonly class Levels
{
    /**
     * The most levels a company may have.
     */
    public const int MAX_LEVELS = 10;

    /**
     * The levels, by ascending threshold.
     *
     * @var list<Level>
     */
    private array $levels;

    /**
     * Orders the levels by threshold; none at all is allowed, and leaves every customer without cashback.
     *
     * @throws InvalidCheckInRules when there are more than MAX_LEVELS, or two levels share a threshold or a name.
     */
    public function __construct(
        public LevelBasis $basis,
        Level ...$levels,
    ) {
        if (count($levels) > self::MAX_LEVELS) {
            throw InvalidCheckInRules::outOfRange('number of levels', count($levels), 0, self::MAX_LEVELS);
        }

        $levels = array_values($levels);
        usort($levels, static fn (Level $one, Level $other): int => $one->threshold <=> $other->threshold);
        $this->ensureDistinct($levels);
        $this->levels = $levels;
    }

    /**
     * Returns the levels of a company that has not set any.
     *
     * @throws InvalidCheckInRules when the constructor refuses an empty list, which it never does.
     */
    public static function none(): self
    {
        return new self(LevelBasis::CheckIns);
    }

    /**
     * Lists the levels, from the lowest threshold to the highest.
     *
     * @return list<Level>
     */
    public function all(): array
    {
        return $this->levels;
    }

    /**
     * Refuses levels that cannot be told apart.
     *
     * @param  list<Level>  $levels  Ordered by threshold.
     *
     * @throws InvalidCheckInRules when two levels share a threshold or a name.
     */
    private function ensureDistinct(array $levels): void
    {
        $names = [];
        $previous = null;

        foreach ($levels as $level) {
            if ($previous === $level->threshold) {
                throw InvalidCheckInRules::sameThreshold($level->threshold);
            }

            $key = mb_strtolower($level->name->value);

            if (isset($names[$key])) {
                throw InvalidCheckInRules::sameName($level->name->value);
            }

            $names[$key] = true;
            $previous = $level->threshold;
        }
    }
}
