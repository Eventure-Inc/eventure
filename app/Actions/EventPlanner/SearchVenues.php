<?php

namespace App\Actions\EventPlanner;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpException;

class SearchVenues
{
    /**
     * How many venues the planner shows at once.
     */
    public const int RESULT_LIMIT = 4;

    /**
     * Radius (meters) biasing results toward the host's coordinates, when
     * given. A bias only nudges ranking; it doesn't exclude venues outside
     * it, which suits a coarse "general area" signal like browser geolocation.
     */
    private const float BIAS_RADIUS_METERS = 50000.0;

    /**
     * Only the Places fields the venue cards use: this keeps the request in
     * the cheapest billing tier that still includes ratings and photos.
     */
    private const string FIELD_MASK = 'places.id,places.displayName,places.formattedAddress,places.location,'
        .'places.rating,places.userRatingCount,places.primaryTypeDisplayName,places.googleMapsUri,'
        .'places.photos,places.businessStatus';

    /**
     * Find real venues matching a text query with Google Places Text Search.
     * Results come straight from Google and aren't stored; only the venue a
     * host finally picks is saved, as part of their event.
     *
     * @return list<Venue>
     *
     * @throws HttpException When Places isn't configured or the search fails.
     */
    public function search(string $query, ?float $latitude = null, ?float $longitude = null): array
    {
        $key = config('services.google_places.key');

        if (! is_string($key) || $key === '') {
            throw new HttpException(503, __('Venue search isn\'t set up yet. You can still enter a location yourself.'));
        }

        $body = [
            'textQuery' => $query,
            'pageSize' => self::RESULT_LIMIT * 2,
        ];

        if ($latitude !== null && $longitude !== null) {
            $body['locationBias'] = [
                'circle' => [
                    'center' => ['latitude' => $latitude, 'longitude' => $longitude],
                    'radius' => self::BIAS_RADIUS_METERS,
                ],
            ];
        }

        try {
            $response = Http::baseUrl((string) config('services.google_places.base_url'))
                ->withHeaders([
                    'X-Goog-Api-Key' => $key,
                    'X-Goog-FieldMask' => self::FIELD_MASK,
                ])
                ->acceptJson()
                ->asJson()
                ->timeout(15)
                ->post('places:searchText', $body);
        } catch (ConnectionException $exception) {
            Log::warning('Google Places could not be reached.', ['message' => $exception->getMessage()]);

            throw new HttpException(504, __('Venue search took too long. Please try again.'));
        }

        if ($response->failed()) {
            Log::warning('Google Places search failed.', [
                'status' => $response->status(),
                'error' => $response->json('error.message'),
            ]);

            throw new HttpException(502, __('Venue search ran into a problem. Please try again.'));
        }

        $places = $response->json('places');

        $venues = [];

        foreach (is_array($places) ? $places : [] as $place) {
            if (is_array($place) && isset($place['id'], $place['displayName']['text'])
                && ($place['businessStatus'] ?? 'OPERATIONAL') === 'OPERATIONAL') {
                $venues[] = Venue::fromPlace($place);
            }
        }

        return array_slice($venues, 0, self::RESULT_LIMIT);
    }
}
