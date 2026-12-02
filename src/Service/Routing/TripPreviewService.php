<?php

declare(strict_types=1);

namespace App\Service\Routing;

use App\Entity\City;
use Symfony\Contracts\Cache\CacheInterface;
use App\Service\Money\Cents;
use Symfony\Contracts\Cache\ItemInterface;

final class TripPreviewService
{
    private const MILLIMES_PER_DIRHAM = 1000;
    private const ROAD_DETOUR_FACTOR = 1.25;
    private const EXACT_PLAN_TTL_SECONDS = 86_400;
    private const ESTIMATED_PLAN_TTL_SECONDS = 3_600;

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
            function (ItemInterface $item) use ($coords): RoutePlan {
                $plan = $this->osrm->route($coords);
                if ($plan === null || count($plan->legKmMeters) !== count($coords) - 1) {
                    $plan = $this->haversinePlan($coords);
                }
                $item->expiresAfter($plan->estimated
                    ? self::ESTIMATED_PLAN_TTL_SECONDS
                    : self::EXACT_PLAN_TTL_SECONDS);

                return $plan;
            }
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
            $legKm[] = (int) round(Haversine::meters($from, $to) * self::ROAD_DETOUR_FACTOR);
        }

        return new RoutePlan(
            totalKmMeters: array_sum($legKm),
            legKmMeters: $legKm,
            geometry: [
                'type' => 'LineString',
                'coordinates' => array_map(
                    static fn (array $point): array => [$point[1], $point[0]],
                    $coords
                ),
            ],
            estimated: true,
        );
    }
}
