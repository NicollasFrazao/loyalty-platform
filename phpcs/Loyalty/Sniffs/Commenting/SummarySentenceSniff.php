<?php

declare(strict_types=1);

namespace Loyalty\Sniffs\Commenting;

use PHP_CodeSniffer\Files\File;
use PHP_CodeSniffer\Sniffs\Sniff;

/**
 * The sniff that requires the summary of a doc comment to be one complete sentence, ending with a
 * full stop.
 *
 * The summary is the text before the first blank line or the first tag, and may span several
 * lines. A doc comment made only of tags, such as the one-line `@var` of a variable, has no summary
 * to check.
 */
final class SummarySentenceSniff implements Sniff
{
    /**
     * Registers the doc comment openers, one per doc comment.
     *
     * @return list<int|string>
     */
    public function register(): array
    {
        return [T_DOC_COMMENT_OPEN_TAG];
    }

    /**
     * Reports a summary whose last line does not end with a full stop, on that line.
     *
     * The `Sniff` interface declares `$stackPtr` without a type, and PHP does not let an
     * implementation narrow it, so the type stays in the doc comment.
     *
     * @param  int  $stackPtr  Position of the doc comment's opener.
     *
     * @phpcsSuppress SlevomatCodingStandard.TypeHints.ParameterTypeHint.MissingNativeTypeHint
     */
    public function process(File $phpcsFile, $stackPtr): void
    {
        $last = $this->summaryEnd($phpcsFile, $stackPtr);

        if ($last === null) {
            return;
        }

        $content = rtrim($phpcsFile->getTokens()[$last]['content']);

        if (str_ends_with($content, '.')) {
            return;
        }

        $phpcsFile->addError('End the doc comment summary with a full stop: it is one complete sentence.', $last, 'MissingFullStop');
    }

    /**
     * Finds the last line of the summary: the text before the first tag and the first blank line.
     *
     * @param  int  $opener  Position of the doc comment's opener.
     * @return int|null The position of the summary's last text token; null when the comment has
     *                  no summary.
     */
    private function summaryEnd(File $phpcsFile, int $opener): ?int
    {
        $tokens = $phpcsFile->getTokens();
        $closer = $tokens[$opener]['comment_closer'];
        $last = null;

        for ($position = $opener + 1; $position < $closer; $position++) {
            $token = $tokens[$position];

            if ($token['code'] === T_DOC_COMMENT_TAG) {
                break;
            }

            if ($token['code'] !== T_DOC_COMMENT_STRING) {
                continue;
            }

            if (
                $last !== null
                && $token['line'] > $tokens[$last]['line'] + 1
            ) {
                break;
            }

            $last = $position;
        }

        return $last;
    }
}
