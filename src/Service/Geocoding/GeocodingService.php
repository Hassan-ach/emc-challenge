<?php

declare(strict_types=1);

namespace App\Service\Geocoding;

use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final class GeocodingService
{
    private const CACHE_TTL_SECONDS = 2_592_000;

    public function __construct(
        private readonly NominatimClientInterface $nominatim,
        private readonly CacheInterface $cache,
    ) {
    }

    public function geocode(string $query): ?GeocodedCity
    {
        $normalized = mb_strtolower(trim($query));
        $cacheKey = 'geocode_'.sha1($normalized);

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($normalized): ?GeocodedCity {
            $result = $this->nominatim->geocode($normalized);
            $item->expiresAfter($result === null ? 3600 : self::CACHE_TTL_SECONDS);

            return $result;
        });
    }

    /**
     * @return list<CitySuggestion>
     */
    public function searchCities(string $query, int $limit = 8): array
    {
        $trimmed = trim($query);
        $normalized = mb_strtolower($trimmed);
        if (mb_strlen($normalized) < 3) {
            return [];
        }

        $cacheKey = 'geocode_search_'.sha1($normalized.'|'.$limit);

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($trimmed, $limit): array {
            $results = $this->nominatim->search($trimmed, $limit);
            $item->expiresAfter($results === [] ? 3600 : self::CACHE_TTL_SECONDS);

            return $results;
        });
    }

    public function resolvePlace(string $osmKey): ?CitySuggestion
    {
        $normalized = strtoupper(trim($osmKey));
        if ($normalized === '' || !preg_match('/^[NWR]\d+$/', $normalized)) {
            return null;
        }

        $cacheKey = 'geocode_osm_'.sha1($normalized);

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($normalized): ?CitySuggestion {
            $result = $this->nominatim->lookupPlace($normalized);
            $item->expiresAfter($result === null ? 3600 : self::CACHE_TTL_SECONDS);

            return $result;
        });
    }

    public function reverseAt(float $latitude, float $longitude): ?CitySuggestion
    {
        if ($latitude < -90.0 || $latitude > 90.0 || $longitude < -180.0 || $longitude > 180.0) {
            return null;
        }

        $cacheKey = 'geocode_reverse_'.sha1(number_format($latitude, 5, '.', '').'|'.number_format($longitude, 5, '.', ''));

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($latitude, $longitude): ?CitySuggestion {
            $result = $this->nominatim->reverse($latitude, $longitude);
            $item->expiresAfter($result === null ? 3600 : self::CACHE_TTL_SECONDS);

            return $result;
        });
    }
}
