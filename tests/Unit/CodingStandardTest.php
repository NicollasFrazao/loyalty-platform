<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/**
 * Runs the local PHP_CodeSniffer standard on a fixture and returns "line:code" for each error.
 *
 * @return list<string>
 */
function sniffErrors(string $fixture): array
{
    $process = new Process([
        PHP_BINARY,
        'vendor/bin/phpcs',
        '--standard=phpcs/Loyalty',
        '--report=json',
        '--no-cache',
        "phpcs/tests/fixtures/{$fixture}",
    ], dirname(__DIR__, 2));
    $process->run();

    /**
     * PHP_CodeSniffer's JSON report: the messages of each file it checked.
     *
     * @var array{files: array<string, array{messages: list<array{line: int, source: string}>}>} $report
     */
    $report = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $messages = array_merge(...array_column(array_values($report['files']), 'messages'));

    return array_map(
        fn (array $message): string => $message['line'].':'.$message['source'],
        $messages,
    );
}

it('reports a TODO or FIXME without an issue number', function (): void {
    expect(sniffErrors('violations.php'))->toBe([
        '9:Loyalty.Commenting.TodoWithIssue.MissingIssue',
        '14:Loyalty.Commenting.TodoWithIssue.MissingIssue',
    ]);
});

it('accepts markers that name their issue, in comments and doc comments', function (): void {
    expect(sniffErrors('compliant.php'))->toBe([]);
});

it('reports a doc comment summary without a full stop, on the summary\'s last line', function (): void {
    expect(sniffErrors('summary-violations.php'))->toBe([
        '6:Loyalty.Commenting.SummarySentence.MissingFullStop',
        '12:Loyalty.Commenting.SummarySentence.MissingFullStop',
        '22:Loyalty.Commenting.SummarySentence.MissingFullStop',
    ]);
});

it('accepts summaries that end with a full stop, on one line or over two, and tag-only doc comments', function (): void {
    expect(sniffErrors('summary-compliant.php'))->toBe([]);
});
