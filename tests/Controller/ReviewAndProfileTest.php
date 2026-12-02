<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Review;
use App\Service\Trip\TripLifecycleService;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ReviewAndProfileTest extends WebTestCase
{
    public function testPassengerCanReviewACompletedTripAndProfileShowsRating(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $driver = $fx->user('driver.rev@example.com', firstName: 'Karim', lastName: 'Said');
        $vehicle = $fx->vehicle($driver, 'RV-111-AA');
        $from = $fx->city('Ouarzazate-R', 30.92, -6.89);
        $to = $fx->city('Marrakech-R', 31.63, -7.98);
        $trip = $fx->trip(
            $driver,
            $vehicle,
            $from,
            $to,
            [],
            new \DateTimeImmutable('2026-11-01 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-11-01 12:00:00', new \DateTimeZone('UTC')),
        );
        $passenger = $fx->user('rider.rev@example.com');
        $booking = $fx->book(
            $passenger,
            $trip,
            0,
            1,
            1,
            new \DateTimeImmutable('2026-10-20 08:00:00', new \DateTimeZone('UTC'))
        );
        static::getContainer()->get(TripLifecycleService::class)->complete(
            $trip,
            $driver,
            new \DateTimeImmutable('2026-11-01 13:00:00', new \DateTimeZone('UTC'))
        );

        $client->loginUser($passenger);
        $crawler = $client->request('GET', '/bookings/'.$booking->getId().'/review');
        $form = $crawler->selectButton('Publier l’avis')->form([
            'review[rating]' => '5',
            'review[comment]' => 'Ponctuel et prudent',
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/my-bookings');
        self::assertNotNull($em->getRepository(Review::class)->findOneBy(['booking' => $booking]));

        $client->request('GET', '/users/'.$driver->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Karim Said');
        self::assertSelectorTextContains('body', '5/5');
    }
}
