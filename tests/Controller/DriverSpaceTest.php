<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Trip;
use App\Entity\TripStatus;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class DriverSpaceTest extends WebTestCase
{
    public function testDriverCanPublishATrip(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $fx->ensureSettings();
        $driver = $fx->user('driver.pub@example.com');
        $vehicle = $fx->vehicle($driver, 'PB-111-AA');
        $from = $fx->city('Fès-D', 34.03, -5.00);
        $to = $fx->city('Tanger-D', 35.76, -5.83);
        $client->loginUser($driver);

        $crawler = $client->request('GET', '/driver/trips/new');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-controller="preview"]');

        $form = $crawler->selectButton('Publier')->form([
            'trip_publish[vehicle]' => (string) $vehicle->getId(),
            'trip_publish[departureCity]' => (string) $from->getId(),
            'trip_publish[arrivalCity]' => (string) $to->getId(),
            'trip_publish[departureAt]' => '2026-12-28T08:00',
            'trip_publish[arrivalAt]' => '2026-12-28T14:00',
            'trip_publish[seatsOffered]' => '3',
            'trip_publish[pricePerSeat]' => '200',
        ]);
        $client->submit($form);
        self::assertResponseRedirects('/driver/trips');

        $trip = $em->getRepository(Trip::class)->findOneBy(['driver' => $driver]);
        self::assertNotNull($trip);
        self::assertSame(TripStatus::Published, $trip->getStatus());
    }

    public function testDriverCanOpenTheManifestOfOwnTripOnly(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $driver = $fx->user('driver.man@example.com');
        $other = $fx->user('other.man@example.com');
        $vehicle = $fx->vehicle($driver, 'MN-111-AA');
        $from = $fx->city('Casablanca-D', 33.57, -7.59);
        $to = $fx->city('Rabat-D', 34.02, -6.84);
        $trip = $fx->trip(
            $driver,
            $vehicle,
            $from,
            $to,
            [],
            new \DateTimeImmutable('2026-12-26 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-26 10:00:00', new \DateTimeZone('UTC')),
        );

        $passenger = $fx->user('passenger.manifest@example.com');
        $fx->book(
            $passenger,
            $trip,
            0,
            1,
            2,
            new \DateTimeImmutable('2026-12-20 08:00:00', new \DateTimeZone('UTC'))
        );

        $client->loginUser($driver);
        $crawler = $client->request('GET', '/driver/trips/'.$trip->getId().'/manifest');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Manifeste');
        $headers = $crawler->filter('thead th')->each(static fn ($node): string => trim($node->text()));
        self::assertContains('Montant payé', $headers);
        self::assertContains('Prix / place', $headers);
        self::assertGreaterThanOrEqual(1, $crawler->filter('tbody tr')->count());

        $client->loginUser($other);
        $client->request('GET', '/driver/trips/'.$trip->getId().'/manifest');
        self::assertResponseStatusCodeSame(403);
    }

    public function testPreviewEndpointRequiresCsrfAndReturnsJson(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $driver = $fx->user('driver.prev@example.com');
        $from = $fx->city('Essaouira-D', 31.51, -9.76);
        $to = $fx->city('Agadir-D', 30.43, -9.60);
        $client->loginUser($driver);
        $crawler = $client->request('GET', '/driver/trips/new');
        $token = (string) $crawler->filter('[data-preview-csrf-value]')->attr('data-preview-csrf-value');

        $client->request('POST', '/trip/preview', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => 'invalid',
        ], json_encode(['cityIds' => [$from->getId(), $to->getId()]], JSON_THROW_ON_ERROR));
        self::assertResponseStatusCodeSame(403);
        $client->request('POST', '/trip/preview', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], json_encode(['cityIds' => [$from->getId(), $to->getId()]], JSON_THROW_ON_ERROR));
        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true);
        self::assertIsArray($payload);
        self::assertArrayHasKey('suggestedPrice', $payload);
        self::assertArrayHasKey('geometry', $payload);
    }
}
