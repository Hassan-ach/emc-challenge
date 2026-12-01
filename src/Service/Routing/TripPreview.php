<?php

declare(strict_types=1);

namespace App\Service\Routing;

final class TripPreview
{
    /**
     * @param list<int> $legKmMeters
     * @param array<mixed>|null $geometry
     */
    public function __construct(
        public readonly int $totalKmMeters,
        public readonly array $legKmMeters,
        public readonly ?array $geometry,
        public readonly bool $estimated,
        public readonly int $suggestedPriceMillimes,
        public readonly int $suggestedPriceDirhams,
    ) {
    }
}
