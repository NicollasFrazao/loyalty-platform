<?php

declare(strict_types=1);

namespace App\Http\Support;

/**
 * The opaque cursor of a collection (ADR 0005): the position the use case gives, in base64url
 * without padding, so a client passes it back and never reads it.
 */
final readonly class OpaqueCursor
{
    /**
     * The characters of base64url, without padding.
     */
    private const string ALPHABET = '/^[A-Za-z0-9_-]+$/D';

    /**
     * Encodes a position as a cursor.
     */
    public static function encode(string $position): string
    {
        return rtrim(strtr(base64_encode($position), '+/', '-_'), '=');
    }

    /**
     * Decodes the position a cursor carries, or returns null when it is not base64url.
     */
    public static function decode(string $cursor): ?string
    {
        if (preg_match(self::ALPHABET, $cursor) !== 1) {
            return null;
        }

        $position = base64_decode(strtr($cursor, '-_', '+/'), true);

        return $position === false ? null : $position;
    }
}
