<?php

declare(strict_types=1);

namespace App\Application\Customer;

use App\Domain\Customer\CustomerField;

/**
 * A change to the profile as the app sends it, a JSON Merge Patch: a field it does not send keeps
 * its value, and a field sent as null or as an empty text is erased.
 */
final readonly class ProfileInput
{
    /**
     * Takes the values as typed and the fields the patch sends.
     *
     * @param  list<CustomerField>  $present  The fields the patch sends; the others keep their value.
     */
    public function __construct(
        public ?string $name = null,
        public ?string $birthDate = null,
        public ?string $document = null,
        public array $present = [],
    ) {}

    /**
     * Tells whether the patch sends the field, a null included.
     */
    public function sends(CustomerField $field): bool
    {
        return in_array($field, $this->present, true);
    }
}
