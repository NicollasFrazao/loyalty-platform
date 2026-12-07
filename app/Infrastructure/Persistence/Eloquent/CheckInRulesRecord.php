<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of `check_in_rules`: the check-in rules a company set.
 *
 * @property int $company_id
 * @property int $cooldown_minutes
 * @property string $confirmation
 * @property string|null $geofence_latitude
 * @property string|null $geofence_longitude
 * @property int|null $geofence_radius_meters
 */
#[Unguarded]
#[Table('check_in_rules', key: 'company_id', incrementing: false, timestamps: false)]
final class CheckInRulesRecord extends Model
{
    /**
     * Casts the numbers.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'cooldown_minutes' => 'integer',
            'geofence_radius_meters' => 'integer',
        ];
    }
}
