<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminCrudWebTest extends WebTestCase
{
    public function testTripIndexRendersEnumStatus(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $driver = $fx->user('driver.admincrud@example.com');
        $vehicle = $fx->vehicle($driver, 'AC-999-ZZ');
        $from = $fx->city('Marrakech-AC', 31.629472, -7.981084);
        $to = $fx->city('Agadir-AC', 30.427755, -9.598107);
        $fx->trip(
            $driver,
            $vehicle,
            $from,
            $to,
            [],
            new \DateTimeImmutable('2026-12-28 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-28 14:00:00', new \DateTimeZone('UTC')),
        );

        $client->loginUser($fx->admin('admin.crudtrip@example.com'));
        $client->request('GET', '/admin/fr/trip');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Publié');
    }

    public function testTripIndexShowsFinishedAfterDriverCompletesTrip(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $driver = $fx->user('driver.adminfinish@example.com');
        $vehicle = $fx->vehicle($driver, 'AC-777-ZZ');
        $from = $fx->city('Marrakech-AF', 31.629472, -7.981084);
        $to = $fx->city('Agadir-AF', 30.427755, -9.598107);
        $departure = new \DateTimeImmutable('2026-11-20 08:00:00', new \DateTimeZone('UTC'));
        $arrival = new \DateTimeImmutable('2026-11-20 14:00:00', new \DateTimeZone('UTC'));
        $trip = $fx->trip($driver, $vehicle, $from, $to, [], $departure, $arrival);
        $lifecycle = static::getContainer()->get(\App\Service\Trip\TripLifecycleService::class);
        $lifecycle->complete($trip, $driver, $departure->modify('+1 hour'));

        $client->loginUser($fx->admin('admin.finishtrip@example.com'));
        $client->request('GET', '/admin/fr/trip');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Terminé');
    }

    public function testBookingIndexShowsRouteInsteadOfInaccessible(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $driver = $fx->user('driver.adminbooking@example.com');
        $passenger = $fx->user('passenger.adminbooking@example.com');
        $vehicle = $fx->vehicle($driver, 'AC-888-ZZ');
        $from = $fx->city('Marrakech-AB', 31.629472, -7.981084);
        $to = $fx->city('Agadir-AB', 30.427755, -9.598107);
        $trip = $fx->trip(
            $driver,
            $vehicle,
            $from,
            $to,
            [],
            new \DateTimeImmutable('2026-12-29 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-29 14:00:00', new \DateTimeZone('UTC')),
        );
        $fx->book($passenger, $trip, 0, 1, 1, new \DateTimeImmutable('2026-06-01 10:00:00', new \DateTimeZone('UTC')));

        $client->loginUser($fx->admin('admin.crudbooking@example.com'));
        $client->request('GET', '/admin/fr/booking');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Marrakech-AB → Agadir-AB');
        self::assertSelectorTextNotContains('body', 'Inaccessible');
    }
}