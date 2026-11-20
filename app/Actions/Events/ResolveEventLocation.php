<?php

namespace App\Actions\Events;

use App\Models\Event;
use Illuminate\Validation\Rule;

class ResolveEventLocation
{
    /**
     * Validation rules for an event's location fields, shared by creating
     * and updating an event.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'location' => ['required', 'string', 'max:255'],
            'location_type' => ['nullable', Rule::in(Event::LOCATION_TYPES)],
            'place_id' => ['nullable', 'string', 'max:255'],
            'formatted_address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * Turn validated input into the event's location columns. A custom
     * place name keeps only its label, so a private location can never be
     * mapped or geocoded by accident. A Google venue without a place ID
     * falls back to a plain address.
     *
     * @param  array<string, mixed>  $validated
     * @return array{location: string, location_type: string, place_id: string|null, formatted_address: string|null, latitude: float|null, longitude: float|null}
     */
    public function resolve(array $validated): array
    {
        /** @var string $location */
        $location = $validated['location'];
        $type = $validated['location_type'] ?? Event::LOCATION_ADDRESS;

        if ($type === Event::LOCATION_CUSTOM) {
            return [
                'location' => $location,
                'location_type' => Event::LOCATION_CUSTOM,
                'place_id' => null,
                'formatted_address' => null,
                'latitude' => null,
                'longitude' => null,
            ];
        }

        $placeId = ($validated['place_id'] ?? null) ?: null;
        $hasCoordinates = isset($validated['latitude'], $validated['longitude']);

        return [
            'location' => $location,
            'location_type' => $type === Event::LOCATION_GOOGLE_PLACE && $placeId !== null
                ? Event::LOCATION_GOOGLE_PLACE
                : Event::LOCATION_ADDRESS,
            'place_id' => $placeId,
            'formatted_address' => ($validated['formatted_address'] ?? null) ?: null,
            'latitude' => $placeId !== null && $hasCoordinates ? (float) $validated['latitude'] : null,
            'longitude' => $placeId !== null && $hasCoordinates ? (float) $validated['longitude'] : null,
        ];
    }
}
