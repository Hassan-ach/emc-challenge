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
        $cacheKey = 'geocode_'.sha1(mb_strtolower(trim($query)));

        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($query): ?GeocodedCity {
            $result = $this->nominatim->geocode($query);
            $item->expiresAfter($result === null ? 3600 : self::CACHE_TTL_SECONDS);

            return $result;
        });
    }
}
