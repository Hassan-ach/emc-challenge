<?php

declare(strict_types=1);

namespace App\Tests\Service\Geocoding;

use App\Service\Geocoding\CitySuggestion;
use App\Service\Geocoding\GeocodedCity;
use App\Service\Geocoding\GeocodingService;
use App\Service\Geocoding\NominatimClientInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class GeocodingServiceTest extends KernelTestCase
{
    public function testCachesTheResultAcrossCalls(): void
    {
        $container = static::getContainer();
        $counter = new class {
            public int $calls = 0;
        };
        $fake = new class($counter) implements NominatimClientInterface {
            public function __construct(private readonly object $counter)
            {
            }

            public function geocode(string $query): GeocodedCity
            {
                ++$this->counter->calls;

                return new GeocodedCity('Marrakech', '31.629472', '-7.981084');
            }

            public function search(string $query, int $limit = 8): array
            {
                return [];
            }

            public function reverse(float $latitude, float $longitude): ?CitySuggestion
            {
                return null;
            }

            public function lookupPlace(string $osmKey): ?CitySuggestion
            {
                return null;
            }
        };

        $service = new GeocodingService($fake, $container->get('cache.app'));

        $first = $service->geocode('Marrakech');
        $second = $service->geocode('Marrakech');

        self::assertNotNull($first);
        self::assertSame('31.629472', $second->latitude);
        self::assertSame(1, $counter->calls);
    }

    public function testCachesAMissForAnHourSoAFailingProviderIsNotRetried(): void
    {
        $container = static::getContainer();
        $counter = new class {
            public int $calls = 0;
        };
        $fake = new class($counter) implements NominatimClientInterface {
            public function __construct(private readonly object $counter)
            {
            }

            public function geocode(string $query): ?GeocodedCity
            {
                ++$this->counter->calls;

                return null;
            }

            public function search(string $query, int $limit = 8): array
            {
                return [];
            }

            public function reverse(float $latitude, float $longitude): ?CitySuggestion
            {
                return null;
            }

            public function lookupPlace(string $osmKey): ?CitySuggestion
            {
                return null;
            }
        };

        $service = new GeocodingService($fake, $container->get('cache.app'));

        $first = $service->geocode('Nowhere');
        $second = $service->geocode('Nowhere');

        self::assertNull($first);
        self::assertNull($second);
        self::assertSame(1, $counter->calls);
    }

    public function testSearchCitiesCachesResultsAndIgnoresShortQueries(): void
    {
        $container = static::getContainer();
        $counter = new class {
            public int $calls = 0;
        };
        $fake = new class($counter) implements NominatimClientInterface {
            public function __construct(private readonly object $counter)
            {
            }

            public function geocode(string $query): ?GeocodedCity
            {
                return null;
            }

            public function search(string $query, int $limit = 8): array
            {
                ++$this->counter->calls;

                return [
                    new CitySuggestion('Marrakech, Maroc', 'Marrakech', 'Marrakech-Safi', '31.629472', '-7.981084'),
                ];
            }

            public function reverse(float $latitude, float $longitude): ?CitySuggestion
            {
                return null;
            }

            public function lookupPlace(string $osmKey): ?CitySuggestion
            {
                return null;
            }
        };

        $service = new GeocodingService($fake, $container->get('cache.app'));

        self::assertSame([], $service->searchCities('ma'));
        self::assertCount(1, $service->searchCities('marr'));
        self::assertCount(1, $service->searchCities('marr'));
        self::assertSame(1, $counter->calls);
    }

    public function testReverseAtRejectsInvalidCoordinates(): void
    {
        $container = static::getContainer();
        $fake = new class implements NominatimClientInterface {
            public function geocode(string $query): ?GeocodedCity
            {
                return null;
            }

            public function search(string $query, int $limit = 8): array
            {
                return [];
            }

            public function reverse(float $latitude, float $longitude): ?CitySuggestion
            {
                self::fail('Nominatim must not be called for invalid coordinates');

                return null;
            }

            public function lookupPlace(string $osmKey): ?CitySuggestion
            {
                return null;
            }
        };

        $service = new GeocodingService($fake, $container->get('cache.app'));

        self::assertNull($service->reverseAt(120.0, 0.0));
    }
}
