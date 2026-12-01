<?php

declare(strict_types=1);

namespace App\Tests\Service\Routing;

use App\Service\Routing\OsrmClient;
use Psr\Log\NullLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

class OsrmClientTest extends TestCase
{
    public function testBuildsUrlWithLngLatOrderAndParsesRoute(): void
    {
        $requests = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$requests): MockResponse {
            $requests[] = $url;

            return new MockResponse((string) json_encode([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 250_000.0,
                    'legs' => [['distance' => 100_000.0], ['distance' => 150_000.0]],
                    'geometry' => ['type' => 'LineString', 'coordinates' => [[-7.0, 31.0]]],
                ]],
            ]));
        });

        $osrm = new OsrmClient($client, new NullLogger(), 'http://router.project-osrm.org');
        $plan = $osrm->route([[31.629472, -7.981084], [30.427755, -9.598107]]);

        self::assertStringContainsString('-7.981084,31.629472;-9.598107,30.427755', $requests[0]);
        self::assertStringContainsString('overview=simplified', $requests[0]);
        self::assertStringContainsString('geometries=geojson', $requests[0]);
        self::assertNotNull($plan);
        self::assertSame(250_000, $plan->totalKmMeters);
        self::assertSame([100_000, 150_000], $plan->legKmMeters);
        self::assertFalse($plan->estimated);
    }

    public function testReturnsNullOnHttpFailure(): void
    {
        $client = new MockHttpClient(fn (): MockResponse => throw new \RuntimeException('osrm down'));
        $osrm = new OsrmClient($client, new NullLogger(), 'http://router.project-osrm.org');

        self::assertNull($osrm->route([[31.0, -7.0], [30.0, -9.0]]));
    }

    public function testReturnsNullOnOsrmErrorPayload(): void
    {
        $client = new MockHttpClient(fn (): MockResponse => new MockResponse(
            (string) json_encode(['code' => 'NoRoute', 'routes' => []])
        ));
        $osrm = new OsrmClient($client, new NullLogger(), 'http://router.project-osrm.org');

        self::assertNull($osrm->route([[31.0, -7.0], [30.0, -9.0]]));
    }
}
