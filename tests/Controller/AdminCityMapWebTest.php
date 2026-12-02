<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Service\Geocoding\CitySuggestion;
use App\Service\Geocoding\GeocodingService;
use App\Service\Geocoding\NominatimClientInterface;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class AdminCityMapWebTest extends WebTestCase
{
    public function testCitySearchRequiresAdmin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/fr/city/city-search?q=marr');

        self::assertResponseRedirects('/login');
    }

    public function testCityReverseRequiresAdmin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/fr/city/city-reverse?lat=31.6&lon=-8');

        self::assertResponseRedirects('/login');
    }

    public function testCitySearchAndReverseJsonForAdmin(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $admin = $fx->admin('admin.citymap@example.com');

        $container = static::getContainer();
        $cache = new ArrayAdapter();
        $nominatim = new class implements NominatimClientInterface {
            public function geocode(string $query): ?\App\Service\Geocoding\GeocodedCity
            {
                return null;
            }

            public function search(string $query, int $limit = 8): array
            {
                return [
                    new CitySuggestion('Ville-Mock, Maroc', 'Ville-Mock', 'Région-Mock', '33.500000', '-5.500000'),
                ];
            }

            public function reverse(float $latitude, float $longitude): CitySuggestion
            {
                return new CitySuggestion('Reverse-Mock, Maroc', 'Reverse-Mock', 'Région-Mock', '33.500000', '-5.500000');
            }

            public function lookupPlace(string $osmKey): CitySuggestion
            {
                return new CitySuggestion('Lookup-Mock, Maroc', 'Lookup-Mock', 'Région-Mock', '30.427755', '-9.598156', $osmKey);
            }
        };
        $container->set(NominatimClientInterface::class, $nominatim);
        $container->set(GeocodingService::class, new GeocodingService($nominatim, $cache));

        $client->loginUser($admin);

        $client->request('GET', '/admin/fr/city/city-search?q=mockville');
        self::assertResponseIsSuccessful();
        $search = json_decode($client->getResponse()->getContent(), true);
        self::assertSame('Ville-Mock', $search['results'][0]['name']);

        $client->request('GET', '/admin/fr/city/city-reverse?lat=33.5&lon=-5.5');
        self::assertResponseIsSuccessful();
        $reverse = json_decode($client->getResponse()->getContent(), true);
        self::assertSame('Reverse-Mock', $reverse['result']['name']);
    }

    public function testCityNewFormExposesMapAndEndpoints(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $admin = $fx->admin('admin.citymap.form@example.com');

        $client->loginUser($admin);
        $client->request('GET', '/admin/fr/city/new');

        self::assertResponseIsSuccessful();
        $html = $client->getResponse()->getContent();
        self::assertIsString($html);
        self::assertStringContainsString('data-city-map', $html);
        self::assertStringContainsString('/admin/fr/city/city-search', $html);
        self::assertStringContainsString('/admin/fr/city/city-reverse', $html);
        self::assertStringContainsString('/admin/fr/city/city-place', $html);
        self::assertStringContainsString('admin-city-map.js', $html);
        self::assertStringContainsString('leaflet', $html);
    }

    public function testCityEditFormRendersWithMap(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $admin = $fx->admin('admin.citymap.edit@example.com');
        $city = $fx->city('VilleCarteEdit', 30.427753, -9.598107, 'Souss-Massa');
        self::assertNotNull($city->getId());

        $client->loginUser($admin);
        $client->request('GET', '/admin/fr/city/'.$city->getId().'/edit');

        self::assertResponseIsSuccessful();
        $html = $client->getResponse()->getContent();
        self::assertIsString($html);
        self::assertStringContainsString('data-city-map', $html);
    }
}