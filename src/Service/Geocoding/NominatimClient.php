<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class NominatimClient implements NominatimClientInterface
{
    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly LoggerInterface $logger,
        private readonly string $baseUrl,
    ) {
    }

    public function geocode(string $query): ?GeocodedCity
    {
        $url = sprintf(
            '%s/search?q=%s&format=jsonv2&limit=1&addressdetails=0',
            rtrim($this->baseUrl, '/'),
            rawurlencode($query)
        );

        try {
            $response = $this->client->request('GET', $url, [
                'headers' => ['User-Agent' => 'covoiturage-regional/1.0 (demo)'],
                'timeout' => 10,
            ]);
            $payload = $response->toArray();
        } catch (\Throwable $error) {
            $this->logger->warning('Nominatim request failed', ['error' => $error->getMessage()]);

            return null;
        }

        if ($payload === [] || !isset($payload[0]['lat'], $payload[0]['lon'])) {
            return null;
        }

        $first = $payload[0];
        if (!is_numeric($first['lat']) || !is_numeric($first['lon'])) {
            return null;
        }

        return new GeocodedCity(
            name: is_string($first['name']) && $first['name'] !== '' ? $first['name'] : $query,
            latitude: (string) number_format((float) $first['lat'], 6, '.', ''),
            longitude: (string) number_format((float) $first['lon'], 6, '.', '')
        );
    }
}
