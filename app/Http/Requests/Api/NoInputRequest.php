<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

/**
 * The input of a route that reads none: any body field or query parameter is refused.
 * `RefuseUnreadInput` validates it on every API route whose action takes no other `ApiRequest`.
 */
final class NoInputRequest extends ApiRequest
{
    /**
     * Returns no rules, so no key is accepted.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [];
    }
}
