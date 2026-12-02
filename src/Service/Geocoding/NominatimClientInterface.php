<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

interface NominatimClientInterface
{
    public function geocode(string $query): ?GeocodedCity;
}
