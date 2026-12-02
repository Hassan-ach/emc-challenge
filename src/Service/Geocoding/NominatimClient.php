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
        $suggestions = $this->search($query, 1);
        if ($suggestions === []) {
            return null;
        }

        $first = $suggestions[0];

        return new GeocodedCity(
            name: $first->name,
            latitude: $first->latitude,
            longitude: $first->longitude,
        );
    }

    public function search(string $query, int $limit = 8): array
    {
        $limit = max(1, min($limit, 10));
        $payload = $this->fetchSearchPayload($query, $limit, true);
        if ($payload === null) {
            return [];
        }

        $suggestions = [];
        foreach ($payload as $row) {
            if (!isset($row['lat'], $row['lon'])) {
                continue;
            }
            if (!is_numeric($row['lat']) || !is_numeric($row['lon'])) {
                continue;
            }

            $name = is_string($row['name'] ?? null) && $row['name'] !== ''
                ? $row['name']
                : $this->nameFromDisplay($row['display_name'] ?? null, $query);
            $label = is_string($row['display_name'] ?? null) && $row['display_name'] !== ''
                ? $row['display_name']
                : $name;
            $region = $this->extractRegion($row['address'] ?? null);

            $suggestions[] = new CitySuggestion(
                label: $label,
                name: $name,
                region: $region,
                latitude: number_format((float) $row['lat'], 6, '.', ''),
                longitude: number_format((float) $row['lon'], 6, '.', ''),
            );
        }

        return $suggestions;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function fetchSearchPayload(string $query, int $limit, bool $withAddressDetails): ?array
    {
        $this->paceRequest();
        $params = [
            'q' => $query,
            'format' => 'jsonv2',
            'limit' => (string) $limit,
            'addressdetails' => $withAddressDetails ? '1' : '0',
            'countrycodes' => 'ma',
        ];
        $url = sprintf('%s/search?%s', rtrim($this->baseUrl, '/'), http_build_query($params));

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

        return $payload;
    }

    private function nameFromDisplay(mixed $displayName, string $fallback): string
    {
        if (!is_string($displayName) || $displayName === '') {
            return $fallback;
        }

        $parts = array_map(trim(...), explode(',', $displayName));

        return $parts[0] !== '' ? $parts[0] : $fallback;
    }

    private function extractRegion(mixed $address): ?string
    {
        if (!is_array($address)) {
            return null;
        }

        foreach (['state', 'region', 'province', 'county'] as $key) {
            $value = $address[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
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