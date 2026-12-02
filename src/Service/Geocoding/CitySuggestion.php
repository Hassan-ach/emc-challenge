<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

final class CitySuggestion
{
    public function __construct(
        public readonly string $label,
        public readonly string $name,
        public readonly ?string $region,
        public readonly string $latitude,
        public readonly string $longitude,
        public readonly ?string $osmKey = null,
    ) {
    }
}