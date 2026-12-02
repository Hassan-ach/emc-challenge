<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Tests\Support\UiFixtures;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class TripBookingWebTest extends WebTestCase
{
    public function testTripDetailIsPublicAndShowsTheStopChainAndMap(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $trip = $this->seedTrip($fx);

        $client->request('GET', '/trips/'.$trip->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Marrakech-T');
        self::assertSelectorExists('[data-controller="map"]');
        self::assertSelectorTextContains('body', 'Essaouira-T');
    }

    public function testBookingFormListsStopsByCityNameWithSeatStepper(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $trip = $this->seedTrip($fx);
        $client->loginUser($fx->user('rider.form@example.com'));

        $crawler = $client->request('GET', '/trips/'.$trip->getId());

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select[name="booking[fromPosition]"]');
        self::assertSelectorExists('select[name="booking[toPosition]"]');
        self::assertSelectorTextContains('select[name="booking[fromPosition]"]', 'Marrakech-T');
        self::assertSelectorTextContains('select[name="booking[toPosition]"]', 'Agadir-T');
        self::assertSelectorExists('[data-qty-stepper]');
        self::assertSelectorExists('[data-qty-minus]');
        self::assertSelectorExists('[data-qty-plus]');
        self::assertSelectorNotExists('.compact-stops');
        self::assertSelectorExists('[data-booking-panel]');
        self::assertSelectorExists('[data-booking-total-price]');
        self::assertSelectorExists('[data-booking-unit-price]');
    }

    public function testPassengerCanBookThroughTheBookingService(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $trip = $this->seedTrip($fx);
        $passenger = $fx->user('rider.book@example.com');
        $client->loginUser($passenger);

        $crawler = $client->request('GET', '/trips/'.$trip->getId());
        $form = $crawler->selectButton('Confirmer et payer (simulation)')->form([
            'booking[fromPosition]' => '0',
            'booking[toPosition]' => '2',
            'booking[seats]' => '1',
        ]);
        $client->submit($form);

        self::assertResponseRedirects('/my-bookings');
        $booking = $em->getRepository(Booking::class)->findOneBy(['passenger' => $passenger]);
        self::assertNotNull($booking);
        self::assertSame(BookingStatus::Confirmed, $booking->getStatus());

        $client->request('GET', '/my-bookings');
        self::assertSelectorTextContains('.result-cities', 'Marrakech-T');
        self::assertSelectorTextContains('.result-cities', 'Agadir-T');
    }

    public function testBoardingDropoffSelectsExcludeInvalidStops(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $trip = $this->seedTrip($fx);
        $client->loginUser($fx->user('rider.choices@example.com'));

        $crawler = $client->request('GET', '/trips/'.$trip->getId());
        self::assertResponseIsSuccessful();

        $fromOptions = $crawler->filter('select[name="booking[fromPosition]"] option')->extract(['value']);
        $toOptions = $crawler->filter('select[name="booking[toPosition]"] option')->extract(['value']);
        self::assertContains('0', $fromOptions);
        self::assertNotContains('2', $fromOptions);
        self::assertContains('2', $toOptions);
        self::assertNotContains('0', $toOptions);
    }

    public function testInvertedPortionSubmitIsRejected(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $trip = $this->seedTrip($fx);
        $passenger = $fx->user('rider.invert@example.com');
        $client->loginUser($passenger);

        $crawler = $client->request('GET', '/trips/'.$trip->getId());
        $token = (string) $crawler->filter('input[name="booking[_token]"]')->attr('value');
        $client->request('POST', '/trips/'.$trip->getId().'/book', [
            'booking' => [
                '_token' => $token,
                'fromPosition' => '1',
                'toPosition' => '0',
                'seats' => '1',
            ],
        ]);

        $client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.flash-bad', 'embarquement');
        self::assertNull($em->getRepository(Booking::class)->findOneBy(['passenger' => $passenger]));
    }

    public function testPassengerWithAnOverlappingBookingSeesATranslatedRefusal(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $trip = $this->seedTrip($fx);
        $passenger = $fx->user('rider.overlap@example.com');
        $fx->book($passenger, $trip, 0, 2, 1, new \DateTimeImmutable('2026-12-02 08:00:00', new \DateTimeZone('UTC')));
        $client->loginUser($passenger);

        $crawler = $client->request('GET', '/trips/'.$trip->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('button[type="submit"]');
        self::assertSelectorTextContains('[data-overlap]', 'itinéraire');
        self::assertStringNotContainsString('overlapping', $crawler->filter('[data-overlap]')->text());
    }

    public function testDriverCannotBookOwnTrip(): void
    {
        $client = static::createClient();
        $fx = new UiFixtures(static::getContainer()->get(EntityManagerInterface::class));
        $trip = $this->seedTrip($fx);
        $client->loginUser($trip->getDriver());

        $client->request('GET', '/trips/'.$trip->getId());
        self::assertSelectorTextContains('body', 'votre propre trajet');

        $client->request('POST', '/trips/'.$trip->getId().'/book', [
            'booking' => ['fromPosition' => 0, 'toPosition' => 2, 'seats' => 1],
        ]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminCannotBook(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $fx = new UiFixtures($em);
        $trip = $this->seedTrip($fx);
        $client->loginUser($fx->admin('admin.book@example.com'));

        $client->request('GET', '/trips/'.$trip->getId());
        self::assertSelectorTextContains('body', 'administrateur');

        $client->request('POST', '/trips/'.$trip->getId().'/book');
        self::assertTrue(in_array($client->getResponse()->getStatusCode(), [302, 403], true));
    }

    private function seedTrip(UiFixtures $fx): \App\Entity\Trip
    {
        $driver = $fx->user('driver.tripweb@example.com');
        $vehicle = $fx->vehicle($driver, 'TW-111-AA');
        $from = $fx->city('Marrakech-T', 31.629472, -7.981084);
        $mid = $fx->city('Essaouira-T', 31.508492, -9.759535);
        $to = $fx->city('Agadir-T', 30.427755, -9.598107);

        return $fx->trip(
            $driver,
            $vehicle,
            $from,
            $to,
            [$mid],
            new \DateTimeImmutable('2026-12-22 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-22 14:00:00', new \DateTimeZone('UTC')),
        );
    }
}
