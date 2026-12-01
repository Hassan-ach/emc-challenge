<?php

declare(strict_types=1);

namespace App\Service\Trip;

final class PriceDistribution
{
    /**
     * Distributes a total price over legs in proportion to their distances; the
     * last leg absorbs the rounding so the parts always sum exactly to the total.
     *
     * @param list<int> $legKmMeters
     * @return list<int> price in cents per leg, sum === totalCents
     */
    public static function distribute(int $totalCents, array $legKmMeters): array
    {
        $totalKmMeters = array_sum($legKmMeters);
        if ($totalKmMeters <= 0) {
            throw new \InvalidArgumentException('Leg distances must be positive');
        }

        $legCount = count($legKmMeters);
        $prices = [];
        $distributed = 0;
        foreach (array_slice($legKmMeters, 0, $legCount - 1) as $legKm) {
            $price = (int) round($totalCents * $legKm / $totalKmMeters);
            $prices[] = $price;
            $distributed += $price;
        }
        $prices[] = $totalCents - $distributed;

        return $prices;
    }
}
