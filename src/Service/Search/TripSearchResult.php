<?php

declare(strict_types=1);

namespace App\Service\Search;

use App\Entity\Trip;

final class TripSearchResult
{
    public function __construct(
        public readonly Trip $trip,
        public readonly int $fromPosition,
        public readonly int $toPosition,
        public readonly int $seatsAvailable,
        public readonly string $fromCity,
        public readonly string $toCity,
    ) {
    }
}
