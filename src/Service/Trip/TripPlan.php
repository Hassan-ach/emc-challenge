<?php

declare(strict_types=1);

namespace App\Service\Trip;

use App\Service\Routing\TripPreview;

final class TripPlan
{
    /**
     * @param list<int> $legPrices
     */
    public function __construct(
        public readonly TripPreview $preview,
        public readonly int $totalCents,
        public readonly array $legPrices,
    ) {
    }
}
