<?php

declare(strict_types=1);

namespace App\Application\Tenancy;

use App\Domain\Tenancy\AlreadyOnStaff;
use App\Domain\Tenancy\EmailTaken;
use App\Domain\Tenancy\InvalidStaffData;
use App\Domain\Tenancy\NewStaffMember;
use App\Domain\Tenancy\NotAllowed;
use App\Domain\Tenancy\PasswordHasher;
use App\Domain\Tenancy\PlainPassword;
use App\Domain\Tenancy\StaffCredentials;
use App\Domain\Tenancy\StaffLimitReached;
use App\Domain\Tenancy\StaffMemberId;
use App\Domain\Tenancy\StaffProfile;
use App\Domain\Tenancy\StaffRepository;

/**
 * The use case that puts a person on the staff of the company the acting staff member acts at,
 * within the plan's limit; only owners may.
 *
 * A person who already has an account, at any company, is assigned to this one as they are: their
 * name and password stay, and the form's are not used.
 */
final readonly class AddStaffMember
{
    /**
     * Takes the staff and the password hasher.
     */
    public function __construct(
        private StaffRepository $staff,
        private PasswordHasher $hasher,
    ) {}

    /**
     * Adds the staff member, with a new account or with the one their email address already has.
     *
     * @throws NotAllowed when the role cannot manage the staff.
     * @throws StaffLimitReached when the plan allows no more staff members.
     * @throws InvalidStaffData when the name, the email or, for a new account, the password is refused.
     * @throws AlreadyOnStaff when the person is already on the company's staff.
     * @throws EmailTaken when an account with the address appeared while this one was being opened.
     */
    public function handle(ActingStaff $acting, StaffInput $input): StaffMemberId
    {
        $acting->ensureCanManageStaff();
        $company = $acting->company->id;
        $this->staff->forCompany($company)->ensureRoomFor($acting->company->plan);
        $profile = StaffProfile::from($input->name, $input->email);
        $existing = $this->staff->credentialsFor($profile->email);

        if ($existing instanceof StaffCredentials) {
            $this->staff->assign($company, $existing->member->id, $input->role);

            return $existing->member->id;
        }

        $password = $this->hasher->hash(PlainPassword::from($input->password));

        return $this->staff->add(new NewStaffMember($company, $profile, $input->role, $password));
    }
}
