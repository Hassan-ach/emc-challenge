<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

final class GeocodedCity
{
    public function __construct(
        public readonly string $name,
        public readonly string $latitude,
        public readonly string $longitude,
    ) {
    }
}
