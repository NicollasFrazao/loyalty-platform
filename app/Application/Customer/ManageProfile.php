<?php

declare(strict_types=1);

namespace App\Application\Customer;

use App\Domain\Customer\Customer;
use App\Domain\Customer\CustomerField;
use App\Domain\Customer\CustomerId;
use App\Domain\Customer\CustomerNotFound;
use App\Domain\Customer\CustomerProfile;
use App\Domain\Customer\CustomerRepository;
use App\Domain\Customer\InvalidCustomerData;
use App\Domain\Shared\Clock;

/**
 * The signed-in customer's own account: reading it and changing the profile (use case).
 */
final readonly class ManageProfile
{
    /**
     * How a birth date is written, in the input and in the API.
     */
    private const string DATE_FORMAT = 'Y-m-d';

    /**
     * Takes the customers and the clock.
     */
    public function __construct(
        private CustomerRepository $customers,
        private Clock $clock,
    ) {}

    /**
     * Returns the customer, profile included.
     *
     * @throws CustomerNotFound when the account was deleted.
     */
    public function show(CustomerId $id): Customer
    {
        return $this->customers->get($id);
    }

    /**
     * Merges the patch onto the profile: the fields it sends change, the others keep their value.
     *
     * @throws InvalidCustomerData when a value is refused.
     * @throws CustomerNotFound when the account was deleted.
     */
    public function update(CustomerId $id, ProfileInput $input): Customer
    {
        $current = $this->customers->get($id)->profile;
        $profile = CustomerProfile::from(
            $this->merged($input, CustomerField::Name, $input->name, $current->name?->value),
            $this->merged($input, CustomerField::BirthDate, $input->birthDate, $current->birthDate?->format(self::DATE_FORMAT)),
            $this->merged($input, CustomerField::Document, $input->document, $current->document?->digits),
            $this->clock->now(),
        );
        $this->customers->saveProfile($id, $profile);

        return $this->customers->get($id);
    }

    /**
     * The text of a field after the patch: the value sent, or the current one when the patch does
     * not send the field; an empty text leaves the value out.
     */
    private function merged(ProfileInput $input, CustomerField $field, ?string $sent, ?string $current): string
    {
        return ($input->sends($field) ? $sent : $current) ?? '';
    }
}
