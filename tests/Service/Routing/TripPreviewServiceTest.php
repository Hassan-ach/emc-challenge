<?php

declare(strict_types=1);

namespace App\Tests\Service\Routing;

use App\Entity\City;
use App\Service\Routing\OsrmClientInterface;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use PHPUnit\Framework\TestCase;

class TripPreviewServiceTest extends TestCase
{
    public function testOsrmSuccessReturnsExactLegsAndSuggestedPrice(): void
    {
        $client = new FakeOsrmClient(new RoutePlan(
            totalKmMeters: 250_000,
            legKmMeters: [100_000, 150_000],
            geometry: ['type' => 'LineString', 'coordinates' => [], 'dummy' => true],
            estimated: false,
        ));

        $service = new TripPreviewService($client, new InMemoryCache());
        $preview = $service->preview($this->marrakechAgadirViaEssaouira(), '0.725');

        self::assertSame(250_000, $preview->totalKmMeters);
        self::assertSame([100_000, 150_000], $preview->legKmMeters);
        self::assertFalse($preview->estimated);
        self::assertSame(181_250, $preview->suggestedPriceMillimes);
        self::assertSame(181, $preview->suggestedPriceDirhams);
    }

    public function testOsrmFailureFallsBackToHaversineAndStillReturnsLegs(): void
    {
        $client = new FakeOsrmClient(null);

        $service = new TripPreviewService($client, new InMemoryCache());
        $preview = $service->preview($this->marrakechAgadirViaEssaouira(), '0.725');

        self::assertTrue($preview->estimated);
        self::assertCount(2, $preview->legKmMeters);
        self::assertSame(array_sum($preview->legKmMeters), $preview->totalKmMeters);
        self::assertGreaterThan(300_000, $preview->totalKmMeters);
        self::assertLessThan(400_000, $preview->totalKmMeters);
        self::assertIsArray($preview->geometry);
        self::assertSame('LineString', $preview->geometry['type'] ?? null);
        self::assertCount(3, $preview->geometry['coordinates'] ?? []);
    }

    public function testSecondPreviewWithSameStopsHitsTheCache(): void
    {
        $client = new FakeOsrmClient(new RoutePlan(
            totalKmMeters: 250_000,
            legKmMeters: [100_000, 150_000],
            geometry: null,
            estimated: false,
        ));

        $service = new TripPreviewService($client, new InMemoryCache());
        $service->preview($this->marrakechAgadirViaEssaouira(), '0.725');
        $service->preview($this->marrakechAgadirViaEssaouira(), '0.725');

        self::assertSame(1, $client->calls);
    }

    /** @return list<City> */
    private function marrakechAgadirViaEssaouira(): array
    {
        return [
            $this->city('Marrakech', 31.629472, -7.981084),
            $this->city('Essaouira', 31.508492, -9.759535),
            $this->city('Agadir', 30.427755, -9.598107),
        ];
    }

    private function city(string $name, float $latitude, float $longitude): City
    {
        $city = new City();
        $city->setName($name);
        $city->setLatitude((string) $latitude);
        $city->setLongitude((string) $longitude);

        return $city;
    }
}
