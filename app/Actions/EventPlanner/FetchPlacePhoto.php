<?php

namespace App\Actions\EventPlanner;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

class FetchPlacePhoto
{
    /**
     * Whether a string is a Places photo resource name, e.g.
     * "places/ChIJ.../photos/AZLasHo...". Only these are ever looked up,
     * so the photo route can't be used to call any other Google endpoint.
     */
    public static function isPhotoName(string $name): bool
    {
        return preg_match('#^places/[A-Za-z0-9_-]{1,300}/photos/[A-Za-z0-9_-]{1,1000}$#', $name) === 1;
    }

    /**
     * Get the short-lived Google URL for a venue photo. The browser is sent
     * there directly, so the server key never reaches it and the photo
     * itself is never stored.
     *
     * @throws HttpException
     */
    public function url(string $name): string
    {
        $key = config('services.google_places.key');

        if (! self::isPhotoName($name)) {
            throw new HttpException(404);
        }

        if (! is_string($key) || $key === '') {
            throw new HttpException(503);
        }

        try {
            $response = Http::baseUrl((string) config('services.google_places.base_url'))
                ->withHeaders(['X-Goog-Api-Key' => $key])
                ->acceptJson()
                ->timeout(10)
                ->get("{$name}/media", [
                    'maxWidthPx' => 800,
                    'skipHttpRedirect' => 'true',
                ]);
        } catch (ConnectionException) {
            throw new HttpException(504);
        }

        $photoUri = $response->json('photoUri');

        if ($response->failed() || ! is_string($photoUri) || ! str_starts_with($photoUri, 'https://')) {
            throw new HttpException(404);
        }

        return $photoUri;
    }
}
