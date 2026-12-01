<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\Entity\City;
use Symfony\Contracts\Cache\CacheInterface;

final class TripPreviewService
{
    private const MILLIMES_PER_DIRHAM = 1000;

    public function __construct(
        private readonly OsrmClientInterface $osrm,
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @param list<City> $cities ordered stops
     */
    public function preview(array $cities, string $suggestedPricePerKm): TripPreview
    {
        $coords = array_map(
            static fn (City $city): array => [(float) $city->getLatitude(), (float) $city->getLongitude()],
            $cities
        );
        $cacheKey = 'route_preview_'.sha1(json_encode($coords));

        $plan = $this->cache->get(
            $cacheKey,
            fn (): RoutePlan => $this->osrm->route($coords) ?? $this->haversinePlan($coords)
        );

        $totalKm = $plan->totalKmMeters / 1000;
        $rateMillimes = Cents::fromDecimalToMillimes($suggestedPricePerKm);
        $suggestedMillimes = (int) round($totalKm * $rateMillimes);

        return new TripPreview(
            totalKmMeters: $plan->totalKmMeters,
            legKmMeters: $plan->legKmMeters,
            geometry: $plan->geometry,
            estimated: $plan->estimated,
            suggestedPriceMillimes: $suggestedMillimes,
            suggestedPriceDirhams: (int) round($suggestedMillimes / self::MILLIMES_PER_DIRHAM),
        );
    }

    /**
     * @param list<array{0: float, 1: float}> $coords
     */
    private function haversinePlan(array $coords): RoutePlan
    {
        $legKm = [];
        foreach (array_slice($coords, 0, -1) as $i => $from) {
            $to = $coords[$i + 1];
            $legKm[] = (int) round(Haversine::meters($from, $to) * 1.25);
        }

        return new RoutePlan(
            totalKmMeters: array_sum($legKm),
            legKmMeters: $legKm,
            geometry: null,
            estimated: true,
        );
    }
}
