<?php

declare(strict_types=1);

namespace App\Service\Routing;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class OsrmClient implements OsrmClientInterface
{
    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly LoggerInterface $logger,
        private readonly string $baseUrl,
    ) {
    }

    public function route(array $coords): ?RoutePlan
    {
        $points = implode(';', array_map(
            static fn (array $c): string => sprintf('%F,%F', $c[1], $c[0]),
            $coords
        ));
        $url = sprintf(
            '%s/route/v1/driving/%s?overview=simplified&geometries=geojson&annotations=distance',
            rtrim($this->baseUrl, '/'),
            $points
        );

        try {
            $response = $this->client->request('GET', $url);
            $payload = $response->toArray();
        } catch (\Throwable $error) {
            $this->logger->warning('OSRM request failed', ['error' => $error->getMessage()]);

            return null;
        }

        $routes = $payload['routes'] ?? [];
        if (($payload['code'] ?? null) !== 'Ok' || $routes === []) {
            $this->logger->warning('OSRM response was not usable', ['code' => $payload['code'] ?? null]);

            return null;
        }
        $route = $routes[0];

        return new RoutePlan(
            totalKmMeters: (int) $route['distance'],
            legKmMeters: array_map(
                static fn (array $leg): int => (int) $leg['distance'],
                $route['legs'] ?? []
            ),
            geometry: $route['geometry'] ?? null,
            estimated: false,
        );
    }
}
