<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request of the customer API, which is strict (api-conventions.md, "Representations"): a body
 * field or query parameter that its rules do not name, at any depth, fails validation with the other
 * invalid fields, each unknown key under its own name.
 *
 * The keys it accepts are the keys of `rules()`, `*` standing for any one segment: a key is known
 * when it is a rule's key or leads to one (`location` leads to `location.latitude`), and the
 * members of a value are checked only when a rule names something inside it.
 */
abstract class ApiRequest extends FormRequest
{
    /**
     * The message of a key that no rule names.
     */
    public const string UNKNOWN = 'The route does not accept this field.';

    /**
     * Returns the rules of the input, by key in dot notation; their keys are the only ones accepted.
     *
     * @return array<string, list<string>>
     */
    abstract public function rules(): array;

    /**
     * Adds the check that refuses every key the rules do not name, run after the rules so it reports
     * with them.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $patterns = array_map(
                static fn (string $key): array => explode('.', $key),
                array_keys($this->rules()),
            );

            foreach (self::unknownKeys($this->validationData(), $patterns, []) as $key) {
                $validator->errors()->add($key, self::UNKNOWN);
            }
        });
    }

    /**
     * The keys of the input, in dot notation, that no pattern names.
     *
     * @param  array<array-key, mixed>  $input  The input, or a value inside it.
     * @param  list<list<string>>  $patterns  The rules' keys, split into segments.
     * @param  list<string>  $path  The segments that lead to the input.
     * @return list<string>
     */
    private static function unknownKeys(array $input, array $patterns, array $path): array
    {
        $unknown = [];

        foreach ($input as $key => $value) {
            $keyPath = [...$path, (string) $key];
            $deepest = self::deepestMatch($patterns, $keyPath);

            if ($deepest === null) {
                $unknown[] = implode('.', $keyPath);

                continue;
            }

            if (
                ! is_array($value)
                || $deepest === count($keyPath)
            ) {
                continue;
            }

            $unknown = [...$unknown, ...self::unknownKeys($value, $patterns, $keyPath)];
        }

        return $unknown;
    }

    /**
     * The most segments of a pattern that the path leads into, or null when it leads into none.
     *
     * @param  list<list<string>>  $patterns  The rules' keys, split into segments.
     * @param  list<string>  $path  The segments of the key.
     */
    private static function deepestMatch(array $patterns, array $path): ?int
    {
        $deepest = null;

        foreach ($patterns as $pattern) {
            if (! self::leadsInto($pattern, $path)) {
                continue;
            }

            $deepest = max($deepest ?? 0, count($pattern));
        }

        return $deepest;
    }

    /**
     * Whether the path is the pattern or the start of it, a `*` of the pattern matching any segment.
     *
     * @param  list<string>  $pattern  The segments of a rule's key.
     * @param  list<string>  $path  The segments of the key.
     */
    private static function leadsInto(array $pattern, array $path): bool
    {
        foreach ($path as $index => $segment) {
            $expected = $pattern[$index] ?? null;

            if (
                $expected !== '*'
                && $expected !== $segment
            ) {
                return false;
            }
        }

        return true;
    }
}
