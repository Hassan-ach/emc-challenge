<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class NominatimClient implements NominatimClientInterface
{
    private ?float $lastRequestAt = null;

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly LoggerInterface $logger,
        private readonly string $baseUrl,
        private readonly float $minIntervalSeconds = 1.0,
    ) {
    }

    public function geocode(string $query): ?GeocodedCity
    {
        $this->paceRequest();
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
            $this->logger->warning('Nominatim request failed', [
                'error' => $error->getMessage(),
                'query' => $query,
            ]);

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
            latitude: number_format((float) $first['lat'], 6, '.', ''),
            longitude: number_format((float) $first['lon'], 6, '.', '')
        );
    }

    private function paceRequest(): void
    {
        if ($this->lastRequestAt === null) {
            $this->lastRequestAt = microtime(true);

            return;
        }

        $elapsed = microtime(true) - $this->lastRequestAt;
        $remaining = $this->minIntervalSeconds - $elapsed;
        if ($remaining > 0) {
            usleep((int) ceil($remaining * 1_000_000));
        }
        $this->lastRequestAt = microtime(true);
    }
}
