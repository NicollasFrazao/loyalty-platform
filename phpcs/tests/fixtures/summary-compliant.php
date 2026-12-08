<?php

declare(strict_types=1);

/**
 * A summary on one line ends with a full stop.
 */
final class SummaryCompliant
{
    /**
     * A summary over two lines ends with a full stop on its last line, wherever the first line
     * stops.
     *
     * A description may follow the blank line without being checked
     *
     * @return list<int>
     */
    public function twoLines(): array
    {
        /** @var list<int> */
        $numbers = [1, 2];

        return $numbers;
    }

    /** A summary on the opening line ends with a full stop too. */
    public function oneLine(): void {}
}
