<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Domain\Shared\InvalidIdentifier;
use App\Domain\Tenancy\AlreadyOnStaff;
use App\Domain\Tenancy\Assignment;
use App\Domain\Tenancy\CompanyId;
use App\Domain\Tenancy\Role;
use App\Domain\Tenancy\StaffMemberId;
use App\Infrastructure\Persistence\Eloquent\CompanyStaffRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use UnexpectedValueException;
use ValueError;

/**
 * The assignments in `company_staff`, read and written for {@see EloquentStaffRepository}; every
 * read of a company's staff is limited to the company's rows.
 */
final class AssignmentRows
{
    /**
     * Lists the company's assignments, by the member's name.
     *
     * @return list<Assignment>
     *
     * @throws UnexpectedValueException when a row holds a value no form writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public static function ofCompany(CompanyId $company): array
    {
        return self::map(self::query()
            ->where('company_staff.company_id', $company->value)
            ->join('users', 'users.id', '=', 'company_staff.user_id')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->select('company_staff.*'));
    }

    /**
     * Lists the member's assignments, by company id.
     *
     * @return list<Assignment>
     *
     * @throws UnexpectedValueException when a row holds a value no form writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public static function ofMember(StaffMemberId $member): array
    {
        return self::map(self::query()->where('user_id', $member->value)->orderBy('company_id'));
    }

    /**
     * Returns the member's assignment to the company, or null when there is none.
     *
     * @throws UnexpectedValueException when the row holds a value no form writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    public static function find(CompanyId $company, StaffMemberId $member): ?Assignment
    {
        return self::map(self::query()->where('company_id', $company->value)->where('user_id', $member->value))[0] ?? null;
    }

    /**
     * Writes the assignment of an existing account to one more company.
     *
     * @throws AlreadyOnStaff when the unique index finds the pair taken.
     */
    public static function assign(CompanyId $company, StaffMemberId $member, Role $role): void
    {
        try {
            self::insert($company, $member->value, $role);
        } catch (UniqueConstraintViolationException) {
            throw AlreadyOnStaff::at($company, $member);
        }
    }

    /**
     * Writes one row of `company_staff`.
     *
     * @param  int  $member  The key of the member's row of `users`.
     *
     * @throws UniqueConstraintViolationException when the member is already on the company's staff.
     */
    public static function insert(CompanyId $company, int $member, Role $role): void
    {
        $record = new CompanyStaffRecord;
        $record->forceFill(['company_id' => $company->value, 'user_id' => $member, 'role' => $role->value]);
        $record->save();
    }

    /**
     * Writes the role on the member's assignment to the company, and tells whether there was one.
     */
    public static function changeRole(CompanyId $company, StaffMemberId $member, Role $role): bool
    {
        // MySQL counts only the rows it changed, so an unchanged role would read as no assignment.
        if (! self::row($company, $member)->exists()) {
            return false;
        }

        self::row($company, $member)->update(['role' => $role->value]);

        return true;
    }

    /**
     * Deletes the member's assignment to the company, and tells whether there was one.
     */
    public static function delete(CompanyId $company, StaffMemberId $member): bool
    {
        return self::row($company, $member)->delete() > 0;
    }

    /**
     * The row of the member's assignment to the company, without its member.
     *
     * @return Builder<CompanyStaffRecord>
     */
    private static function row(CompanyId $company, StaffMemberId $member): Builder
    {
        return CompanyStaffRecord::query()->where('company_id', $company->value)->where('user_id', $member->value);
    }

    /**
     * The rows of `company_staff`, each with its member.
     *
     * @return Builder<CompanyStaffRecord>
     */
    private static function query(): Builder
    {
        return CompanyStaffRecord::query()->with('member');
    }

    /**
     * Maps the rows the query finds to assignments.
     *
     * @param  Builder<CompanyStaffRecord>  $query  The rows to map.
     * @return list<Assignment>
     *
     * @throws UnexpectedValueException when a row holds a value no form writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    private static function map(Builder $query): array
    {
        return array_values($query->get()->map(self::toAssignment(...))->all());
    }

    /**
     * Maps a row, with its member loaded, to the assignment it stands for.
     *
     * @throws UnexpectedValueException when the row holds a value no form writes.
     * @throws InvalidIdentifier when a key column holds a value that is not positive, which no row does.
     */
    private static function toAssignment(CompanyStaffRecord $record): Assignment
    {
        try {
            $role = Role::from($record->role);
        } catch (ValueError $invalid) {
            throw new UnexpectedValueException("The assignment {$record->id} holds a role no form writes.", 0, $invalid);
        }

        return new Assignment(StaffRows::toMember($record->member), new CompanyId($record->company_id), $role);
    }
}
