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

        self::assertStringContainsString('/search?', $requests[0]);
        self::assertStringContainsString('q=Marrakech', $requests[0]);
        self::assertStringContainsString('countrycodes=ma', $requests[0]);
        self::assertStringContainsString('limit=1', $requests[0]);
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

    public function testSearchParsesSeveralResultsWithRegion(): void
    {
        $client = new MockHttpClient(fn (): MockResponse => new MockResponse(
            (string) json_encode([
                [
                    'display_name' => 'Marrakech, Marrakech-Safi, Maroc',
                    'name' => 'Marrakech',
                    'lat' => '31.629472',
                    'lon' => '-7.981084',
                    'address' => ['state' => 'Marrakech-Safi'],
                ],
                [
                    'display_name' => 'Marra, Maroc',
                    'name' => 'Marra',
                    'lat' => '30.100000',
                    'lon' => '-8.200000',
                    'address' => ['state' => 'Souss-Massa'],
                ],
            ])
        ));
        $nominatim = new NominatimClient($client, new NullLogger(), 'https://nominatim.openstreetmap.org', 0);

        $results = $nominatim->search('mar', 5);

        self::assertCount(2, $results);
        self::assertSame('Marrakech', $results[0]->name);
        self::assertSame('Marrakech-Safi', $results[0]->region);
        self::assertSame('Marra', $results[1]->name);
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
