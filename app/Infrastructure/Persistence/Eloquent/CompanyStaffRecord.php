<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A row of `company_staff`: the assignment of a staff member to a company, with their role there.
 *
 * Nothing is mass-assigned: only the staff repository and the factories write it.
 *
 * @property int $id
 * @property int $company_id
 * @property int $user_id
 * @property string $role
 * @property-read User $member
 */
#[Table('company_staff')]
final class CompanyStaffRecord extends Model
{
    /**
     * Relates the assignment to the staff member it is of.
     *
     * @return BelongsTo<User, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
