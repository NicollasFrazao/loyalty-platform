<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Shared\InvalidName;
use App\Domain\Shared\Name;
use App\Domain\Tenancy\EmailAddress;
use App\Domain\Tenancy\HashedPassword;
use App\Domain\Tenancy\InvalidStaffData;
use App\Domain\Tenancy\StaffCredentials;
use App\Domain\Tenancy\StaffMember;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffProfile;
use App\Infrastructure\Persistence\Eloquent\User;
use UnexpectedValueException;

/**
 * The staff accounts in the framework's `users` table, read for {@see EloquentStaffRepository};
 * {@see NewAccountRows} writes them, and their assignments are {@see AssignmentRows}'.
 */
final class StaffRows
{
    /**
     * Maps a row of `users` to the staff member it stands for.
     *
     * @throws UnexpectedValueException when the row holds a value no form writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public static function toMember(User $user): StaffMember
    {
        try {
            return new StaffMember(
                new StaffMemberId($user->id),
                new StaffProfile(Name::from($user->name), EmailAddress::from($user->email)),
            );
        } catch (InvalidName|InvalidStaffData $invalid) {
            throw new UnexpectedValueException("The staff member {$user->id} holds a value no form writes.", 0, $invalid);
        }
    }

    /**
     * Finds the account that signs in with the address, with its hash.
     *
     * @throws UnexpectedValueException when the row holds a value no form writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public static function credentialsFor(EmailAddress $email): ?StaffCredentials
    {
        $user = User::query()->where('email', $email->value)->first();

        return $user === null ? null : new StaffCredentials(self::toMember($user), new HashedPassword($user->getAuthPassword()));
    }
}
