<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class I18nWebTest extends WebTestCase
{
    public function testHomeDefaultsToFrench(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorExists('html[dir="ltr"]');
        self::assertSelectorTextContains('h1', 'Covoiturage régional');
    }

    public function testSwitchingToEnglishTranslatesTheHomeHeading(): void
    {
        $client = static::createClient();
        $client->request('GET', '/locale/en');
        self::assertResponseRedirects('/');
        $client->followRedirect();

        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('h1', 'Regional carpooling');
        self::assertSelectorExists('a[href="/locale/fr"]');
    }

    public function testSwitchingToArabicSetsRtl(): void
    {
        $client = static::createClient();
        $client->request('GET', '/locale/ar');
        self::assertResponseRedirects('/');
        $client->followRedirect();

        self::assertSelectorExists('html[lang="ar"][dir="rtl"]');
        self::assertSelectorTextContains('h1', 'كوفوراج جهوي');
    }

    public function testUnknownLocaleIsNotRouted(): void
    {
        $client = static::createClient();
        $client->request('GET', '/locale/de');

        self::assertResponseStatusCodeSame(404);
    }

    public function testLocalePersistsOnTheSearchPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/locale/en');
        $client->followRedirect();
        $client->request('GET', '/search');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('h1', 'Search for a trip');
    }
}
