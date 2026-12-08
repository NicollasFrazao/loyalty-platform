<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Application\Customer\ProfileInput;
use App\Domain\Customer\CustomerField;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A change to the customer's profile, a JSON Merge Patch (`application/merge-patch+json`, RFC 7396)
 * of a name, a birth date ("YYYY-MM-DD") and a CPF: a field left out keeps its value, and a field
 * sent as null is erased.
 */
final class ProfileRequest extends FormRequest
{
    /**
     * The longest text the fields accept; the domain allows less.
     */
    private const int MAX_LENGTH = 255;

    /**
     * Returns the shape of the input.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            CustomerField::Name->value => ['nullable', 'string', 'max:'.self::MAX_LENGTH],
            CustomerField::BirthDate->value => ['nullable', 'string', 'max:'.self::MAX_LENGTH],
            CustomerField::Document->value => ['nullable', 'string', 'max:'.self::MAX_LENGTH],
        ];
    }

    /**
     * Builds the input of the use case, with the fields the body sends, a null included.
     */
    public function toInput(): ProfileInput
    {
        $fields = [CustomerField::Name, CustomerField::BirthDate, CustomerField::Document];

        return new ProfileInput(
            $this->text(CustomerField::Name),
            $this->text(CustomerField::BirthDate),
            $this->text(CustomerField::Document),
            array_values(array_filter($fields, fn (CustomerField $field): bool => $this->has($field->value))),
        );
    }

    /**
     * The text sent for a field, or null when it is null or not sent.
     */
    private function text(CustomerField $field): ?string
    {
        $value = $this->input($field->value);

        return is_string($value) ? $value : null;
    }
}
