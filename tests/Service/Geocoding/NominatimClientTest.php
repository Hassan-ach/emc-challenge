<?php

declare(strict_types=1);

namespace App\Tests\Service\Geocoding;

use App\Service\Geocoding\GeocodedCity;
use App\Service\Geocoding\NominatimClient;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class NominatimClientTest extends TestCase
{
    public function testBuildsTheSearchUrlWithTheRequiredUserAgent(): void
    {
        $requests = [];
        $capturedOptions = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests, &$capturedOptions): MockResponse {
            $requests[] = $url;
            $capturedOptions[] = $options;

            return new MockResponse((string) json_encode(self::payload()));
        });

        $nominatim = new NominatimClient($client, new NullLogger(), 'https://nominatim.openstreetmap.org', 0);
        $result = $nominatim->geocode('Marrakech');

        self::assertStringContainsString('/search?q=Marrakech&format=jsonv2&limit=1&addressdetails=0', $requests[0]);
        self::assertSame('User-Agent: covoiturage-regional/1.0 (demo)', $capturedOptions[0]['normalized_headers']['user-agent'][0]);
        self::assertNotNull($result);
    }

    public function testParsesTheFirstResult(): void
    {
        $client = new MockHttpClient(fn (): MockResponse => new MockResponse(
            (string) json_encode(self::payload())
        ));
        $nominatim = new NominatimClient($client, new NullLogger(), 'https://nominatim.openstreetmap.org', 0);

        $result = $nominatim->geocode('Marrakech');

        self::assertNotNull($result);
        self::assertSame('Marrakech', $result->name);
        self::assertSame('31.629472', $result->latitude);
        self::assertSame('-7.981084', $result->longitude);
    }

    public function testReturnsNullWhenThereIsNoResult(): void
    {
        $client = new MockHttpClient(fn (): MockResponse => new MockResponse('[]'));
        $nominatim = new NominatimClient($client, new NullLogger(), 'https://nominatim.openstreetmap.org', 0);

        self::assertNull($nominatim->geocode('Nowhere'));
    }

    public function testReturnsNullOnHttpFailure(): void
    {
        $client = new MockHttpClient(fn (): MockResponse => throw new \RuntimeException('nominatim down'));
        $nominatim = new NominatimClient($client, new NullLogger(), 'https://nominatim.openstreetmap.org', 0);

        self::assertNull($nominatim->geocode('Marrakech'));
    }

    public function testReturnsNullOnAnUnexpectedPayload(): void
    {
        $client = new MockHttpClient(fn (): MockResponse => new MockResponse('<html>oops</html>'));
        $nominatim = new NominatimClient($client, new NullLogger(), 'https://nominatim.openstreetmap.org', 0);

        self::assertNull($nominatim->geocode('Marrakech'));
    }

    private static function payload(): array
    {
        return [[
            'display_name' => 'Marrakech, Maroc',
            'name' => 'Marrakech',
            'lat' => '31.629472',
            'lon' => '-7.981084',
        ]];
    }
}
