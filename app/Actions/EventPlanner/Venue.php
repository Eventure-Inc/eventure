<?php

namespace App\Actions\EventPlanner;

/**
 * One Google Places result, shaped for the planner's venue cards.
 */
final readonly class Venue
{
    /**
     * @param  list<array{name: string, uri: string|null}>  $photoAttributions
     */
    public function __construct(
        public string $placeId,
        public string $name,
        public ?string $address,
        public ?float $latitude,
        public ?float $longitude,
        public ?float $rating,
        public ?int $ratingCount,
        public ?string $category,
        public ?string $mapsUrl,
        public ?string $photoName,
        public array $photoAttributions,
    ) {}

    /**
     * @param  array<string, mixed>  $place  A place from the Places API (New).
     */
    public static function fromPlace(array $place): self
    {
        /** @var array<string, mixed>|null $photo */
        $photo = is_array($place['photos'] ?? null) ? ($place['photos'][0] ?? null) : null;
        $photoName = is_array($photo) && is_string($photo['name'] ?? null) && FetchPlacePhoto::isPhotoName($photo['name'])
            ? $photo['name']
            : null;

        return new self(
            placeId: (string) $place['id'],
            name: (string) ($place['displayName']['text'] ?? ''),
            address: is_string($place['formattedAddress'] ?? null) ? $place['formattedAddress'] : null,
            latitude: is_numeric($place['location']['latitude'] ?? null) ? (float) $place['location']['latitude'] : null,
            longitude: is_numeric($place['location']['longitude'] ?? null) ? (float) $place['location']['longitude'] : null,
            rating: is_numeric($place['rating'] ?? null) ? (float) $place['rating'] : null,
            ratingCount: is_numeric($place['userRatingCount'] ?? null) ? (int) $place['userRatingCount'] : null,
            category: is_string($place['primaryTypeDisplayName']['text'] ?? null) ? $place['primaryTypeDisplayName']['text'] : null,
            mapsUrl: is_string($place['googleMapsUri'] ?? null) ? $place['googleMapsUri'] : null,
            photoName: $photoName,
            photoAttributions: $photoName === null ? [] : self::attributions($photo['authorAttributions'] ?? null),
        );
    }

    /**
     * The photographers Google asks us to credit under a photo.
     *
     * @return list<array{name: string, uri: string|null}>
     */
    private static function attributions(mixed $authors): array
    {
        $credits = [];

        foreach (is_array($authors) ? $authors : [] as $author) {
            if (is_array($author) && is_string($author['displayName'] ?? null)) {
                $credits[] = [
                    'name' => $author['displayName'],
                    'uri' => is_string($author['uri'] ?? null) && str_starts_with($author['uri'], 'https://') ? $author['uri'] : null,
                ];
            }
        }

        return $credits;
    }

    /**
     * @return array{placeId: string, name: string, address: string|null, latitude: float|null, longitude: float|null, rating: float|null, ratingCount: int|null, category: string|null, mapsUrl: string|null, photoUrl: string|null, photoAttributions: list<array{name: string, uri: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'placeId' => $this->placeId,
            'name' => $this->name,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'rating' => $this->rating,
            'ratingCount' => $this->ratingCount,
            'category' => $this->category,
            'mapsUrl' => $this->mapsUrl,
            'photoUrl' => $this->photoName === null ? null : route('event-planner.photo', ['name' => $this->photoName]),
            'photoAttributions' => $this->photoAttributions,
        ];
    }
}
