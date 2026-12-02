<?php

declare(strict_types=1);

namespace App\Tests\Service\Geocoding;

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
        };

        $service = new GeocodingService($fake, $container->get('cache.app'));

        $first = $service->geocode('Nowhere');
        $second = $service->geocode('Nowhere');

        self::assertNull($first);
        self::assertNull($second);
        self::assertSame(1, $counter->calls);
    }
}
