<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class SearchControllerTest extends WebTestCase
{
    public function testSearchPageIsPublic(): void
    {
        $client = static::createClient();
        $client->request('GET', '/search');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Rechercher un trajet');
    }

    public function testSearchShowsSeatsAvailableForTheRequestedPortion(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $from = $fx->city('Marrakech-S', 31.629472, -7.981084);
        $to = $fx->city('Agadir-S', 30.427755, -9.598107);
        $driver = $fx->user('driver.search@example.com');
        $vehicle = $fx->vehicle($driver, 'SR-111-AA');
        $fx->trip(
            $driver,
            $vehicle,
            $from,
            $to,
            [],
            new \DateTimeImmutable('2026-12-20 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-20 14:00:00', new \DateTimeZone('UTC')),
            3,
            '180.00'
        );

        $crawler = $client->request('GET', '/search', [
            'departure' => (string) $from->getId(),
            'arrival' => (string) $to->getId(),
            'date' => '2026-12-20',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'place');
        self::assertTrue($crawler->filter('.result-card')->count() >= 1);
        self::assertSelectorExists('a[href*="/trips/"]');
    }
}
