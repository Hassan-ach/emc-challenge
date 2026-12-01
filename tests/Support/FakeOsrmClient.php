<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Service\Routing\OsrmClientInterface;
use App\Service\Routing\RoutePlan;

class FakeOsrmClient implements OsrmClientInterface
{
    public int $calls = 0;

    public function __construct(
        private readonly ?RoutePlan $plan
    ) {
    }

    public function route(array $coords): ?RoutePlan
    {
        ++$this->calls;

        return $this->plan;
    }
}
