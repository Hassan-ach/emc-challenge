<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Trip;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Service\Trip\TripStopNames;
use PHPUnit\Framework\TestCase;

final class TripStopNamesTest extends TestCase
{
    public function testFormatsARouteWithCityNames(): void
    {
        $trip = new Trip();
        $trip->addStop($this->stop($trip, 0, 'Marrakech'));
        $trip->addStop($this->stop($trip, 1, 'Essaouira'));
        $trip->addStop($this->stop($trip, 2, 'Agadir'));

        self::assertSame('Marrakech → Agadir', TripStopNames::formatRoute($trip, 0, 2));
        self::assertSame('Essaouira → Agadir', TripStopNames::formatRoute($trip, 1, 2));
    }

    private function stop(Trip $trip, int $position, string $name): TripStop
    {
        $city = new City();
        $city->setName($name);
        $city->setLatitude('31.0');
        $city->setLongitude('-7.0');
        $city->setRegion('Test');

        $stop = new TripStop();
        $stop->setPosition($position);
        $stop->setCity($city);
        $stop->setScheduledAt(new \DateTimeImmutable('2026-12-01 08:00:00', new \DateTimeZone('UTC')));

        return $stop;
    }
}