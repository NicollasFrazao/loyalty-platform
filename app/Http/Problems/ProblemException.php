<?php

declare(strict_types=1);

namespace App\Http\Problems;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * An HTTP error that names its problem, extension members included, so the renderer answers with
 * exactly that problem rather than the one its status alone would give.
 */
final class ProblemException extends HttpException
{
    /**
     * The problem the customer API answers with.
     */
    public readonly Problem $problem;

    /**
     * Takes the problem's code, its extension members and the error that caused it.
     *
     * @param  array<string, string>  $extensions  Extension members (RFC 9457, section 3.2).
     */
    public function __construct(ProblemCode $code, array $extensions = [], ?Throwable $previous = null)
    {
        $this->problem = new Problem($code, extensions: $extensions);

        parent::__construct($code->status(), $code->detail(), $previous);
    }
}
