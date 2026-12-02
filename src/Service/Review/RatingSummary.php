<?php

declare(strict_types=1);

namespace App\Service\Review;

final class RatingSummary
{
    public function __construct(
        public readonly float $average,
        public readonly int $count,
    ) {
    }
}
