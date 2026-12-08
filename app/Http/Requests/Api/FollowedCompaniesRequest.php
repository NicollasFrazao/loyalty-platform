<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domain\Customer\InvalidCursor;
use App\Http\Support\OpaqueCursor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * A page of the companies the customer follows: `limit` companies at most, after the `cursor` the
 * previous page gave (api-conventions.md, "Collections").
 */
final class FollowedCompaniesRequest extends FormRequest
{
    /**
     * How many companies a page holds when the request does not say.
     */
    private const int DEFAULT_LIMIT = 50;

    /**
     * The most companies a page holds.
     */
    private const int MAX_LIMIT = 200;

    /**
     * The longest cursor accepted; the API's own are far shorter.
     */
    private const int MAX_CURSOR_LENGTH = 200;

    /**
     * Returns the shape of the query string.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_LIMIT],
            'cursor' => ['sometimes', 'string', 'max:'.self::MAX_CURSOR_LENGTH],
        ];
    }

    /**
     * Returns how many companies the page holds.
     */
    public function limit(): int
    {
        return $this->integer('limit', self::DEFAULT_LIMIT);
    }

    /**
     * Returns the position the cursor carries; null for the first page.
     *
     * @throws ValidationException when the cursor is not base64url.
     */
    public function position(): ?string
    {
        if (! $this->has('cursor')) {
            return null;
        }

        return OpaqueCursor::decode($this->string('cursor')->toString())
            ?? throw self::invalidCursor(InvalidCursor::unreadable()->getMessage());
    }

    /**
     * Builds the validation failure of a cursor the API did not give.
     */
    public static function invalidCursor(string $message): ValidationException
    {
        return ValidationException::withMessages(['cursor' => $message]);
    }
}
