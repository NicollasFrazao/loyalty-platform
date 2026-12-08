<?php

declare(strict_types=1);

/**
 * A summary on one line without a full stop
 */
final class SummaryViolations
{
    /**
     * A summary over two lines whose last line
     * has no full stop
     *
     * @return list<int>
     */
    public function twoLines(): array
    {
        return [1, 2];
    }

    /**
     * A summary followed by a tag at once
     * @throws LogicException when it is called.
     */
    public function tagAfterSummary(): void
    {
        throw new LogicException('Not here.');
    }
}
