<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class NominatimClient implements NominatimClientInterface
{
    private const MOROCCO_VIEWBOX = '-17.0,21.0,-1.0,36.0';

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

        $payload = $this->rankSearchRows($payload);
        $suggestions = [];
        foreach (array_slice($payload, 0, $limit) as $row) {
            $suggestion = $this->suggestionFromRow($row, $query);
            if ($suggestion !== null) {
                $suggestions[] = $suggestion;
            }
        }

        return $suggestions;
    }

    public function lookupPlace(string $osmKey): ?CitySuggestion
    {
        if (!preg_match('/^[NWR]\d+$/', $osmKey)) {
            return null;
        }

        $this->paceRequest();
        $url = sprintf(
            '%s/lookup?%s',
            rtrim($this->baseUrl, '/'),
            http_build_query([
                'osm_ids' => $osmKey,
                'format' => 'jsonv2',
                'addressdetails' => '1',
            ])
        );

        try {
            $response = $this->client->request('GET', $url, [
                'headers' => ['User-Agent' => 'covoiturage-regional/1.0 (demo)'],
                'timeout' => 10,
            ]);
            $payload = $response->toArray();
        } catch (\Throwable $error) {
            $this->logger->warning('Nominatim lookup failed', [
                'error' => $error->getMessage(),
                'osm_key' => $osmKey,
            ]);

            return null;
        }

        if ($payload === [] || !is_array($payload[0] ?? null)) {
            return null;
        }

        /** @var array<string, mixed> $row */
        $row = $payload[0];

        return $this->suggestionFromRow($row, '');
    }

    public function reverse(float $latitude, float $longitude): ?CitySuggestion
    {
        $this->paceRequest();
        $params = [
            'lat' => $this->formatCoordinate($latitude),
            'lon' => $this->formatCoordinate($longitude),
            'format' => 'jsonv2',
            'addressdetails' => '1',
            'zoom' => '18',
        ];
        $url = sprintf('%s/reverse?%s', rtrim($this->baseUrl, '/'), http_build_query($params));

        try {
            $response = $this->client->request('GET', $url, [
                'headers' => ['User-Agent' => 'covoiturage-regional/1.0 (demo)'],
                'timeout' => 10,
            ]);
            /** @var array<string, mixed> $row */
            $row = $response->toArray();
        } catch (\Throwable $error) {
            $this->logger->warning('Nominatim reverse failed', [
                'error' => $error->getMessage(),
                'latitude' => $latitude,
                'longitude' => $longitude,
            ]);

            return null;
        }

        $suggestion = $this->suggestionFromRow($row, '');
        if ($suggestion === null) {
            return null;
        }

        return new CitySuggestion(
            label: $suggestion->label,
            name: $suggestion->name,
            region: $suggestion->region,
            latitude: $this->formatCoordinate($latitude),
            longitude: $this->formatCoordinate($longitude),
            osmKey: $suggestion->osmKey,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private function suggestionFromRow(array $row, string $nameFallback): ?CitySuggestion
    {
        $coordinates = $this->coordinatesFromRow($row);
        if ($coordinates === null) {
            return null;
        }

        [$latitude, $longitude] = $coordinates;

        $name = is_string($row['name'] ?? null) && $row['name'] !== ''
            ? $row['name']
            : $this->nameFromDisplay($row['display_name'] ?? null, $nameFallback);
        if ($name === '') {
            $name = $this->nameFromPlace($row['address'] ?? null) ?? $nameFallback;
        }
        if ($name === '') {
            return null;
        }
        $label = is_string($row['display_name'] ?? null) && $row['display_name'] !== ''
            ? $row['display_name']
            : $name;
        $region = $this->extractRegion($row['address'] ?? null);

        return new CitySuggestion(
            label: $label,
            name: $name,
            region: $region,
            latitude: $this->formatCoordinate($latitude),
            longitude: $this->formatCoordinate($longitude),
            osmKey: $this->osmKeyFromRow($row),
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{0: float, 1: float}|null
     */
    private function coordinatesFromRow(array $row): ?array
    {
        $osmType = is_string($row['osm_type'] ?? null) ? $row['osm_type'] : '';
        if ($osmType === 'node'
            && isset($row['lat'], $row['lon'])
            && is_numeric($row['lat'])
            && is_numeric($row['lon'])) {
            return [(float) $row['lat'], (float) $row['lon']];
        }

        $class = is_string($row['class'] ?? null) ? $row['class'] : '';
        $type = is_string($row['type'] ?? null) ? $row['type'] : '';
        if ($class === 'place'
            && in_array($type, ['city', 'town', 'village', 'hamlet', 'municipality'], true)
            && isset($row['lat'], $row['lon'])
            && is_numeric($row['lat'])
            && is_numeric($row['lon'])) {
            return [(float) $row['lat'], (float) $row['lon']];
        }

        if (isset($row['boundingbox']) && is_array($row['boundingbox']) && count($row['boundingbox']) === 4) {
            $box = array_map(static fn ($value): float => (float) $value, $row['boundingbox']);

            return [($box[0] + $box[1]) / 2, ($box[2] + $box[3]) / 2];
        }

        if (isset($row['lat'], $row['lon']) && is_numeric($row['lat']) && is_numeric($row['lon'])) {
            return [(float) $row['lat'], (float) $row['lon']];
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function rankSearchRows(array $rows): array
    {
        usort($rows, function (array $left, array $right): int {
            return $this->placeScore($right) <=> $this->placeScore($left);
        });

        return $rows;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function placeScore(array $row): int
    {
        $score = 0;
        $class = is_string($row['class'] ?? null) ? $row['class'] : '';
        $type = is_string($row['type'] ?? null) ? $row['type'] : '';
        $osmType = is_string($row['osm_type'] ?? null) ? $row['osm_type'] : '';

        if ($osmType === 'node') {
            $score += 80;
        }
        if ($class === 'place') {
            $score += 100;
            if (in_array($type, ['city', 'town'], true)) {
                $score += 60;
            }
            if (in_array($type, ['village', 'municipality', 'hamlet'], true)) {
                $score += 35;
            }
        }
        if ($class === 'boundary' && $type === 'administrative') {
            $score += 25;
        }

        $importance = is_numeric($row['importance'] ?? null) ? (float) $row['importance'] : 0.0;
        $score += (int) round($importance * 20);

        return $score;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function osmKeyFromRow(array $row): ?string
    {
        $type = $row['osm_type'] ?? null;
        $id = $row['osm_id'] ?? null;
        if (!is_string($type) || !is_numeric($id)) {
            return null;
        }

        return match ($type) {
            'node' => 'N'.$id,
            'way' => 'W'.$id,
            'relation' => 'R'.$id,
            default => null,
        };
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
            'limit' => (string) min(20, $limit * 3),
            'addressdetails' => $withAddressDetails ? '1' : '0',
            'countrycodes' => 'ma',
            'dedupe' => '1',
            'featuretype' => 'settlement',
            'viewbox' => self::MOROCCO_VIEWBOX,
            'bounded' => '1',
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

    private function formatCoordinate(float $value): string
    {
        return sprintf('%.6f', $value);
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

    /**
     * @param array<string, mixed>|mixed $address
     */
    private function nameFromPlace(mixed $address): ?string
    {
        if (!is_array($address)) {
            return null;
        }

        foreach (['city', 'town', 'village', 'municipality', 'hamlet'] as $key) {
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