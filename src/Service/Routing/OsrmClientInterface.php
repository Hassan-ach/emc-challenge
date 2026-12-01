<?php

declare(strict_types=1);

namespace App\Service\Routing;

interface OsrmClientInterface
{
    /**
     * @param list<array{0: float, 1: float}> $coords lat/lng pairs, in stop order
     */
    public function route(array $coords): ?RoutePlan;
}
