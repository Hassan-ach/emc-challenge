<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

interface NominatimClientInterface
{
    public function geocode(string $query): ?GeocodedCity;

    /**
     * @return list<CitySuggestion>
     */
    public function search(string $query, int $limit = 8): array;

    public function reverse(float $latitude, float $longitude): ?CitySuggestion;

    public function lookupPlace(string $osmKey): ?CitySuggestion;
}
