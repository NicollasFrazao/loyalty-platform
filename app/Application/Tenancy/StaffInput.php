<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\Role;
use SensitiveParameter;

/**
 * A staff member to add as the form sends them: name, email address, role and first password; the
 * name and the password are used only when the address has no account yet.
 */
final readonly class StaffInput
{
    /**
     * Takes the name, the email address, the role and the password, as typed.
     */
    public function __construct(
        public string $name,
        public string $email,
        public Role $role,
        #[SensitiveParameter] public string $password,
    ) {}
}
