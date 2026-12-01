<?php

declare(strict_types=1);

namespace App\Service\Routing;

final class Haversine
{
    private const EARTH_RADIUS_METERS = 6_371_000;

    /** @param array{0: float, 1: float} $from lat/lng */
    public static function meters(array $from, array $to): int
    {
        [$latFrom, $lngFrom] = $from;
        [$latTo, $lngTo] = $to;

        $latDelta = deg2rad($latTo - $latFrom);
        $lngDelta = deg2rad($lngTo - $lngFrom);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($latFrom)) * cos(deg2rad($latTo)) * sin($lngDelta / 2) ** 2;

        return (int) round(self::EARTH_RADIUS_METERS * 2 * asin(min(1.0, sqrt($a))));
    }
}
