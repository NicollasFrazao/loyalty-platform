<?php

declare(strict_types=1);

namespace App\Http\Requests\Api;

use App\Domain\CheckIn\Coordinates;
use App\Domain\CheckIn\InvalidCheckInRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A check-in from the app, with the phone's location when the app has one: a company with a
 * geofence refuses a check-in without it.
 */
final class CheckInRequest extends FormRequest
{
    /**
     * Returns the shape of the input: an optional `location` with both degrees.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'location' => ['nullable', 'array:latitude,longitude'],
            'location.latitude' => ['required_with:location', 'numeric', 'between:-90,90'],
            'location.longitude' => ['required_with:location', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * Returns where the phone was; null when the app sent no location.
     *
     * @throws InvalidCheckInRules when a degree is outside its range (the rules refuse it first).
     */
    public function location(): ?Coordinates
    {
        if (! $this->filled('location')) {
            return null;
        }

        return new Coordinates($this->float('location.latitude'), $this->float('location.longitude'));
    }
}
