<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\EmailTaken;
use App\Domain\Tenancy\NewStaffMember;
use App\Domain\Tenancy\StaffMemberId;
use App\Infrastructure\Persistence\Eloquent\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * The writer of a new staff account for {@see EloquentStaffRepository}: its row of `users` and its
 * first assignment, together or not at all.
 */
final readonly class NewAccountRows
{
    /**
     * Takes the connection whose transaction holds the two rows together.
     */
    public function __construct(private ConnectionInterface $connection) {}

    /**
     * Writes the account's row and its first assignment, in one transaction.
     *
     * @throws EmailTaken when the unique index finds the address taken.
     * @throws InvalidIdentifier when the table gives a key that is not positive, which it never does.
     */
    public function open(NewStaffMember $member): StaffMemberId
    {
        try {
            return $this->connection->transaction(static function () use ($member): StaffMemberId {
                $user = new User;
                $user->forceFill([
                    'name' => $member->profile->name->value,
                    'email' => $member->profile->email->value,
                    'password' => $member->password->value,
                ]);
                $user->save();
                AssignmentRows::insert($member->company, $user->id, $member->role);

                return new StaffMemberId($user->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw EmailTaken::create();
        }
    }
}
