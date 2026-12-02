<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ErrorPagesWebTest extends WebTestCase
{
    public function testUnknownPublicRouteShowsNotFoundPage(): void
    {
        $client = static::createClient(['debug' => false]);
        $client->request('GET', '/no-such-rihla-page');

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextContains('h1', 'Page introuvable');
        self::assertSelectorExists('a[href="/"]');
    }

    public function testAdminForbiddenShowsErrorPage(): void
    {
        $client = static::createClient(['debug' => false]);
        $user = (new UiFixtures(static::getContainer()->get(EntityManagerInterface::class)))
            ->user('customer.errors@example.com');
        $client->loginUser($user);

        $client->request('GET', '/admin/fr');
        self::assertResponseStatusCodeSame(403);
        self::assertSelectorTextContains('h1', 'Accès refusé');
    }

    public function testUnknownAdminRouteShowsAdminStyledNotFound(): void
    {
        $client = static::createClient(['debug' => false]);
        $admin = (new UiFixtures(static::getContainer()->get(EntityManagerInterface::class)))
            ->admin('admin.errors@example.com');
        $client->loginUser($admin);

        $client->request('GET', '/admin/fr/no-such-resource');
        self::assertResponseStatusCodeSame(404);
        self::assertSelectorExists('body.error-shell--admin');
        self::assertSelectorTextContains('h1', 'Page introuvable');
    }
}