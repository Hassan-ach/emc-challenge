<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\BookingStatus;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PassengerSpaceTest extends WebTestCase
{
    public function testMyBookingsRequiresAuthentication(): void
    {
        $client = static::createClient();
        $client->request('GET', '/my-bookings');

        self::assertResponseRedirects('/login');
    }

    public function testPassengerSeesRefundTiersAndCanCancel(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $driver = $fx->user('driver.pass@example.com');
        $vehicle = $fx->vehicle($driver, 'PS-111-AA');
        $from = $fx->city('Rabat-P', 34.02, -6.84);
        $to = $fx->city('Tanger-P', 35.76, -5.83);
        $trip = $fx->trip(
            $driver,
            $vehicle,
            $from,
            $to,
            [],
            new \DateTimeImmutable('2026-12-24 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-24 12:00:00', new \DateTimeZone('UTC')),
        );
        $passenger = $fx->user('rider.pass@example.com');
        $booking = $fx->book(
            $passenger,
            $trip,
            0,
            1,
            1,
            new \DateTimeImmutable('2026-12-02 08:00:00', new \DateTimeZone('UTC'))
        );

        $client->loginUser($passenger);
        $crawler = $client->request('GET', '/my-bookings');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'remboursement');

        $form = $crawler->selectButton('Annuler')->form();
        $client->submit($form);
        self::assertResponseRedirects('/my-bookings');

        $em->clear();
        $fresh = $em->getRepository(\App\Entity\Booking::class)->find($booking->getId());
        self::assertSame(BookingStatus::Cancelled, $fresh?->getStatus());
    }
}
