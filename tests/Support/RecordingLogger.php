<?php

declare(strict_types=1);

namespace Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * A log that keeps every line, with its level and context, so a test can read what was written.
 */
final class RecordingLogger extends AbstractLogger
{
    /**
     * Every line written, in order.
     *
     * @var list<array{level: string, message: string, context: array<array-key, mixed>}>
     */
    public array $lines = [];

    /**
     * Keeps the line.
     *
     * @param  array<array-key, mixed>  $context  The line's context.
     */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = ['level' => is_string($level) ? $level : 'unknown', 'message' => (string) $message, 'context' => $context];
    }

    /**
     * Returns the level of every line, in order.
     *
     * @return list<string>
     */
    public function levels(): array
    {
        return array_column($this->lines, 'level');
    }

    /**
     * Returns everything written, levels, messages and contexts, as one text to search.
     */
    public function text(): string
    {
        return (string) json_encode($this->lines);
    }
}
