<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class I18nWebTest extends WebTestCase
{
    public function testNavShowsDisplayNameInsteadOfEmailWhenLoggedIn(): void
    {
        $client = static::createClient();
        $fx = new \App\Tests\Support\UiFixtures(static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class));
        $user = $fx->user('nav.label@example.com');

        $client->loginUser($user);
        $crawler = $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.nav-user-name', $user->getDisplayName());
        self::assertStringNotContainsString('@', $crawler->filter('.nav-user')->text());
    }

    public function testHomeDefaultsToFrench(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('html[lang="fr"]');
        self::assertSelectorExists('html[dir="ltr"]');
        self::assertSelectorTextContains('h1', 'Une place, deux arrêts');
    }

    public function testSwitchingToEnglishTranslatesTheHomeHeading(): void
    {
        $client = static::createClient();
        $client->request('GET', '/locale/en');
        self::assertResponseRedirects('/');
        $client->followRedirect();

        self::assertSelectorExists('html[lang="en"]');
        self::assertSelectorTextContains('h1', 'One seat, two stops');
        self::assertSelectorExists('a[href="/locale/fr"]');
    }

    public function testSwitchingToArabicSetsRtl(): void
    {
        $client = static::createClient();
        $client->request('GET', '/locale/ar');
        self::assertResponseRedirects('/');
        $client->followRedirect();

        self::assertSelectorExists('html[lang="ar"][dir="rtl"]');
        self::assertSelectorTextContains('h1', 'مقعد واحد، محطتان');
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

    public function testBookingDomainErrorsHaveCatalogEntries(): void
    {
        static::createClient();
        $translator = static::getContainer()->get(TranslatorInterface::class);

        self::assertSame(
            'Vous avez déjà une réservation confirmée sur ce trajet pour ce même itinéraire.',
            $translator->trans('error.booking.overlapping', [], 'messages', 'fr')
        );
        self::assertSame(
            'You already have a confirmed booking on this trip for the same route.',
            $translator->trans('error.booking.overlapping', [], 'messages', 'en')
        );
        self::assertSame(
            'لديك بالفعل حجز مؤكد على هذه الرحلة لنفس المسار.',
            $translator->trans('error.booking.overlapping', [], 'messages', 'ar')
        );
    }
}
