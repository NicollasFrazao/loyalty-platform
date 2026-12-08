<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Http\Problems\ProblemCode;
use App\Http\Problems\ProblemException;
use JsonException;

/**
 * A strong `ETag` (RFC 9110, section 8.8.3): a hash of the representation a resource answers with,
 * so it changes exactly when what the client saw does (ADR 0005).
 */
final readonly class EntityTag
{
    /**
     * How many hexadecimal digits of the SHA-256 the tag keeps: 128 bits, more than enough to tell
     * two versions of one resource apart.
     */
    private const int LENGTH = 32;

    /**
     * Holds the tag, quotes included.
     */
    private function __construct(public string $value) {}

    /**
     * Computes the tag of a representation.
     *
     * @param  array<array-key, mixed>  $representation  The JSON the resource answers with.
     *
     * @throws JsonException when the representation cannot be encoded.
     */
    public static function of(array $representation): self
    {
        $json = json_encode($representation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return new self('"'.substr(hash('sha256', $json), 0, self::LENGTH).'"');
    }

    /**
     * Lets a change through only when `If-Match` names this tag: the resource is edited by hand, so
     * the header is required (ADR 0005).
     *
     * @param  string|null  $ifMatch  The header, or null when the request has none.
     *
     * @throws ProblemException when the header is missing (428) or does not name the tag (412).
     */
    public function assertMatchedBy(?string $ifMatch): void
    {
        if ($ifMatch === null) {
            throw new ProblemException(ProblemCode::PreconditionRequired);
        }

        if (! $this->isMatchedBy($ifMatch)) {
            throw new ProblemException(ProblemCode::PreconditionFailed);
        }
    }

    /**
     * Whether an `If-Match` header lets a change through: `*`, or a list naming this tag.
     *
     * The comparison is strong, so a weak tag (`W/"…"`) never matches.
     */
    private function isMatchedBy(string $ifMatch): bool
    {
        $tags = array_map(trim(...), explode(',', $ifMatch));

        return in_array('*', $tags, true)
            || in_array($this->value, $tags, true);
    }
}
