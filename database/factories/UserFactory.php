<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Role;
use App\Infrastructure\Persistence\Eloquent\CompanyRecord;
use App\Infrastructure\Persistence\Eloquent\CompanyStaffRecord;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * The factory of staff accounts with fake names and e-mails and the password `password`, on no
 * company's staff unless {@see UserFactory::memberOf()} assigns them.
 *
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    /** Length of the fake remember-me token. */
    private const int REMEMBER_TOKEN_LENGTH = 10;

    /** The hash of `password`, computed once per process because hashing is slow on purpose. */
    private static ?string $passwordHash = null;

    /**
     * Defines the attributes of a new user.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$passwordHash ??= Hash::make('password'),
            'remember_token' => Str::random(self::REMEMBER_TOKEN_LENGTH),
        ];
    }

    /**
     * Assigns the staff member, once created, to the company with the role; call it again for each
     * further company.
     */
    public function memberOf(CompanyRecord $company, Role $role = Role::Operator): self
    {
        return $this->afterCreating(static function (User $user) use ($company, $role): void {
            $assignment = new CompanyStaffRecord;
            $assignment->forceFill(['company_id' => $company->id, 'user_id' => $user->id, 'role' => $role->value]);
            $assignment->save();
        });
    }
}
