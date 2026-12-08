<?php

declare(strict_types=1);

namespace App\Http\Problems;

/**
 * A problem details document (RFC 9457) of the customer API: one of the fixed codes and, for a
 * validation failure, the invalid fields as JSON Pointers into the request body.
 */
final readonly class Problem
{
    /**
     * Takes the code and the invalid fields.
     *
     * @param  list<array{pointer: string, detail: string}>  $errors  The invalid fields, each with
     *                                                                its pointer; empty unless the
     *                                                                request failed validation.
     * @param  array<string, string>  $extensions  Extension members (RFC 9457, section 3.2) the
     *                                             problem adds, such as when to try again.
     */
    public function __construct(
        public ProblemCode $code,
        public array $errors = [],
        public array $extensions = [],
    ) {}

    /**
     * Builds a validation failure from the messages of each field, as the validator keys them.
     *
     * @param  array<array-key, mixed>  $messages  The messages by field, in dot notation
     *                                             (`birth_date`, `items.0.x`), as Laravel's
     *                                             validator returns them, untyped.
     */
    public static function invalidFields(array $messages): self
    {
        $errors = [];

        foreach ($messages as $field => $details) {
            foreach (is_array($details) ? $details : [$details] as $detail) {
                $errors[] = ['pointer' => self::pointer((string) $field), 'detail' => is_string($detail) ? $detail : ''];
            }
        }

        return new self(ProblemCode::ValidationFailed, $errors);
    }

    /**
     * Converts a field in dot notation to its JSON Pointer (RFC 6901): `items.0.x` is `/items/0/x`.
     */
    public static function pointer(string $field): string
    {
        $tokens = array_map(
            static fn (string $token): string => str_replace(['~', '/'], ['~0', '~1'], $token),
            explode('.', $field),
        );

        return '/'.implode('/', $tokens);
    }

    /**
     * Returns the HTTP status the problem is answered with.
     */
    public function status(): int
    {
        return $this->code->status();
    }

    /**
     * Returns the document's members, with the id of the request it answers, then its extension
     * members.
     *
     * @return array<string, mixed>
     */
    public function toArray(string $requestId): array
    {
        $document = [
            'type' => $this->code->type(),
            'title' => $this->code->title(),
            'status' => $this->code->status(),
            'detail' => $this->code->detail(),
            'code' => $this->code->value,
            'request_id' => $requestId,
        ];

        if ($this->errors !== []) {
            $document['errors'] = $this->errors;
        }

        return $document + $this->extensions;
    }
}
