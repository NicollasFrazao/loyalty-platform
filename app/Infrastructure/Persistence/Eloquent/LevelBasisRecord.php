<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;

/**
 * A row of `level_bases`: what a company's level thresholds count.
 *
 * @property int $company_id
 * @property string $basis
 */
#[Unguarded]
#[Table('level_bases', key: 'company_id', incrementing: false, timestamps: false)]
final class LevelBasisRecord extends Model {}
