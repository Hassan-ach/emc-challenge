<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Service\Geocoding\CitySuggestion;
use App\Service\Geocoding\GeocodingService;
use App\Service\Geocoding\NominatimClientInterface;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminCitySearchWebTest extends WebTestCase
{
    public function testCitySearchRequiresAdmin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/fr/city/city-search?q=marr');

        self::assertResponseRedirects('/login');
    }

    public function testCitySearchReturnsJsonForAdmin(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $admin = $fx->admin('admin.citysearch@example.com');

        static::getContainer()->set(NominatimClientInterface::class, new class implements NominatimClientInterface {
            public function geocode(string $query): ?\App\Service\Geocoding\GeocodedCity
            {
                return null;
            }

            public function search(string $query, int $limit = 8): array
            {
                return [
                    new CitySuggestion('Marrakech, Maroc', 'Marrakech', 'Marrakech-Safi', '31.629472', '-7.981084'),
                ];
            }
        });

        $client->loginUser($admin);
        $client->request('GET', '/admin/fr/city/city-search?q=marr');

        self::assertResponseIsSuccessful();
        $payload = json_decode($client->getResponse()->getContent(), true);
        self::assertIsArray($payload);
        self::assertSame('Marrakech', $payload['results'][0]['name']);
    }
}