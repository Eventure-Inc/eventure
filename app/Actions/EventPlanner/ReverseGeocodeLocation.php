<?php

namespace App\Actions\EventPlanner;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ReverseGeocodeLocation
{
    /**
     * The address component types that make a usable "City, ST" label,
     * most specific first.
     */
    private const array LOCALITY_TYPES = ['locality', 'postal_town', 'administrative_area_level_3'];

    /**
     * Resolve coordinates to a short area label (e.g. "Flint, MI") for the
     * planner's criteria. Best-effort: any failure returns null, so the
     * host is simply asked for their area in chat instead, as before.
     */
    public function resolve(float $latitude, float $longitude): ?string
    {
        $key = config('services.google_places.key');

        if (! is_string($key) || $key === '') {
            return null;
        }

        try {
            $response = Http::baseUrl((string) config('services.google_geocoding.base_url'))
                ->acceptJson()
                ->timeout(8)
                ->get('json', [
                    'latlng' => "{$latitude},{$longitude}",
                    'key' => $key,
                ]);
        } catch (ConnectionException $exception) {
            Log::warning('Google Geocoding could not be reached.', ['message' => $exception->getMessage()]);

            return null;
        }

        if ($response->failed() || $response->json('status') !== 'OK') {
            return null;
        }

        $components = $response->json('results.0.address_components');

        return is_array($components) ? $this->labelFrom($components) : null;
    }

    /**
     * @param  array<int, mixed>  $components
     */
    private function labelFrom(array $components): ?string
    {
        $city = null;
        $state = null;

        foreach ($components as $component) {
            if (! is_array($component) || ! is_array($component['types'] ?? null)) {
                continue;
            }

            if ($city === null && array_intersect(self::LOCALITY_TYPES, $component['types']) !== []) {
                $city = $component['long_name'] ?? null;
            }

            if ($state === null && in_array('administrative_area_level_1', $component['types'], true)) {
                $state = $component['short_name'] ?? null;
            }
        }

        return match (true) {
            is_string($city) && is_string($state) => "{$city}, {$state}",
            is_string($city) => $city,
            is_string($state) => $state,
            default => null,
        };
    }
}
