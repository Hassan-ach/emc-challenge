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
        $normalized = mb_strtolower(trim($query));
        if (mb_strlen($normalized) < 3) {
            return [];
        }

        $cacheKey = 'geocode_search_'.sha1($normalized.'|'.$limit);

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($normalized, $limit): array {
            $results = $this->nominatim->search($normalized, $limit);
            $item->expiresAfter($results === [] ? 3600 : self::CACHE_TTL_SECONDS);

            return $results;
        });
    }
}
