<?php

declare(strict_types=1);

namespace App\Http\Requests\BackOffice;

use App\Domain\Tenancy\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

/**
 * The form that changes a staff member's role: the new role only.
 *
 * The company is the one in the URL and the member the one in the path; never fields.
 */
final class StaffRoleRequest extends FormRequest
{
    /**
     * Returns the shape of the input.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(Role::class)],
        ];
    }

    /**
     * Returns the validated role.
     *
     * @throws UnexpectedValueException when the validated role is missing.
     */
    public function role(): Role
    {
        return $this->enum('role', Role::class) ?? throw new UnexpectedValueException('The validated role is missing.');
    }
}
