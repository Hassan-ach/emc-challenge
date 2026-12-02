<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AdminBackOfficeTest extends WebTestCase
{
    public function testAdminAreaIsForbiddenForCustomers(): void
    {
        $client = static::createClient();
        $user = (new UiFixtures(static::getContainer()->get(EntityManagerInterface::class)))
            ->user('customer.admin@example.com');
        $client->loginUser($user);
        $client->request('GET', '/admin/fr');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAnonymousIsRedirectedFromAdmin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/fr');
        $client->followRedirect();
        self::assertResponseRedirects('/login');
    }

    public function testAdminRootRedirectsToLocaleDashboard(): void
    {
        $client = static::createClient();
        $admin = (new UiFixtures(static::getContainer()->get(EntityManagerInterface::class)))
            ->admin('admin.root@example.com');
        $client->loginUser($admin);

        $client->request('GET', '/admin');
        self::assertResponseRedirects('/admin/fr');
        $client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    public function testAdminCanOpenTheDashboardAndCityCrud(): void
    {
        $client = static::createClient();
        $admin = (new UiFixtures(static::getContainer()->get(EntityManagerInterface::class)))
            ->admin('admin.ui@example.com');
        $client->loginUser($admin);

        $client->request('GET', '/admin/fr');
        self::assertResponseIsSuccessful();

        $client->request('GET', '/admin/fr?crudControllerFqcn='.urlencode(\App\Controller\Admin\CityCrudController::class));
        self::assertTrue($client->getResponse()->isSuccessful() || $client->getResponse()->isRedirection());
    }

    public function testLegacyAdminPathRedirectsWithLocaleInUrl(): void
    {
        $client = static::createClient();
        $admin = (new UiFixtures(static::getContainer()->get(EntityManagerInterface::class)))
            ->admin('admin.legacypath@example.com');
        $client->loginUser($admin);

        $client->request('GET', '/admin/review');
        self::assertResponseRedirects('/admin/fr/review');
        $client->followRedirect();
        self::assertResponseIsSuccessful();

        $client->request('GET', '/admin/review?_locale=ar');
        self::assertResponseRedirects('/admin/ar/review');
    }

    public function testAdminHonoursLocaleInUrl(): void
    {
        $client = static::createClient();
        $admin = (new UiFixtures(static::getContainer()->get(EntityManagerInterface::class)))
            ->admin('admin.locale.ui@example.com');
        $client->loginUser($admin);

        $client->request('GET', '/admin/en');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Trips');
        self::assertSelectorTextContains('body', 'Bookings');
    }
}
