<?php

declare(strict_types=1);

namespace App\Tests\Service\Trip;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\TripAdminLifecycle;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripCreationService;
use App\Service\Trip\TripLifecycleService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TripLifecycleServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private TripLifecycleService $service;

    private Trip $trip;

    private User $driver;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->ensureSettings();
        $this->seedTrip();
        $this->service = new TripLifecycleService($this->em);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        self::ensureKernelShutdown();
    }

    public function testOwnerCompletesTheTripAfterDeparture(): void
    {
        $now = new \DateTimeImmutable('2026-12-03 15:00:00', new \DateTimeZone('UTC'));

        $this->service->complete($this->trip, $this->driver, $now);

        self::assertNotNull($this->trip->getCompletedAt());
        self::assertTrue($this->service->isCompleted($this->trip, $now));
    }

    public function testOwnerRepublishesACancelledTrip(): void
    {
        $this->trip->setStatus(\App\Entity\TripStatus::Cancelled);
        $this->em->flush();

        $this->service->republish($this->trip, $this->driver);

        self::assertSame(\App\Entity\TripStatus::Published, $this->trip->getStatus());
    }

    public function testRepublishRefusesATripWhoseDepartureHasPassed(): void
    {
        $this->trip->setStatus(\App\Entity\TripStatus::Cancelled);
        $this->em->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('A trip whose departure has passed cannot be republished');
        $this->service->republish(
            $this->trip,
            $this->driver,
            new \DateTimeImmutable('2026-12-04 08:00:00', new \DateTimeZone('UTC'))
        );
    }

    public function testRepublishRefusesACompletedTrip(): void
    {
        $this->trip->setStatus(\App\Entity\TripStatus::Cancelled);
        $this->trip->setCompletedAt(new \DateTimeImmutable('2026-12-03 14:00:00', new \DateTimeZone('UTC')));
        $this->em->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('A completed trip cannot be republished');
        $this->service->republish($this->trip, $this->driver);
    }

    public function testRepublishRefusesAPublishedTrip(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only a cancelled trip can be republished');
        $this->service->republish($this->trip, $this->driver);
    }

    public function testRepublishRefusesANonOwner(): void
    {
        $this->trip->setStatus(\App\Entity\TripStatus::Cancelled);
        $this->em->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only the trip owner can republish it');
        $this->service->republish($this->trip, $this->user('republish-outsider@example.com'));
    }

    public function testOnlyTheOwnerCanCompleteTheTrip(): void
    {
        $other = $this->user('not-owner@example.com');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('owner');

        $this->service->complete($this->trip, $other);
    }

    public function testCannotCompleteBeforeDeparture(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('departure');

        $this->service->complete($this->trip, $this->driver, new \DateTimeImmutable('2026-12-03 07:00:00', new \DateTimeZone('UTC')));
    }

    public function testCompletionIsDerivedAfterArrivalPlusTheGracePeriod(): void
    {
        $justAfter = new \DateTimeImmutable('2026-12-03 16:00:01', new \DateTimeZone('UTC'));
        $withinGrace = new \DateTimeImmutable('2026-12-03 15:30:00', new \DateTimeZone('UTC'));

        self::assertTrue($this->service->isCompleted($this->trip, $justAfter));
        self::assertFalse($this->service->isCompleted($this->trip, $withinGrace));
        self::assertFalse($this->service->isCompleted($this->trip, new \DateTimeImmutable('2026-12-03 15:59:59', new \DateTimeZone('UTC'))));
        self::assertTrue($this->service->isCompleted($this->trip, new \DateTimeImmutable('2026-12-03 16:00:00', new \DateTimeZone('UTC'))));
    }

    public function testACancelledTripIsNeverCompleted(): void
    {
        $this->trip->setStatus(\App\Entity\TripStatus::Cancelled);

        self::assertFalse($this->service->isCompleted($this->trip, new \DateTimeImmutable('2026-12-04 00:00:00', new \DateTimeZone('UTC'))));
    }

    public function testAdminLifecycleMatchesCompletionAndCancellation(): void
    {
        $afterGrace = new \DateTimeImmutable('2026-12-03 16:00:00', new \DateTimeZone('UTC'));

        self::assertSame(TripAdminLifecycle::Published, $this->service->adminLifecycle(
            $this->trip,
            new \DateTimeImmutable('2026-12-03 12:00:00', new \DateTimeZone('UTC'))
        ));
        self::assertSame(TripAdminLifecycle::Finished, $this->service->adminLifecycle($this->trip, $afterGrace));

        $this->service->complete($this->trip, $this->driver, new \DateTimeImmutable('2026-12-03 15:00:00', new \DateTimeZone('UTC')));
        self::assertSame(TripAdminLifecycle::Finished, $this->service->adminLifecycle($this->trip));

        $this->trip->setStatus(\App\Entity\TripStatus::Cancelled);
        self::assertSame(TripAdminLifecycle::Cancelled, $this->service->adminLifecycle($this->trip, $afterGrace));
    }

    public function testATripWithABookingIsImmutable(): void
    {
        $rider = $this->user('lifecycle-rider@example.com');
        $booking = new Booking();
        $booking->setTrip($this->trip);
        $booking->setPassenger($rider);
        $booking->setFromPosition(0);
        $booking->setToPosition(1);
        $booking->setSeats(1);
        $booking->setPrice('160.00');
        $this->em->persist($booking);
        $this->em->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('reservation');

        $this->service->assertEditable($this->trip);
    }

    public function testATripWithoutBookingsIsEditable(): void
    {
        $this->service->assertEditable($this->trip);
        $this->expectNotToPerformAssertions();
    }

    private function ensureSettings(): void
    {
        if ($this->em->find(PlatformSetting::class, 1) === null) {
            $this->em->persist(PlatformSetting::defaults());
            $this->em->flush();
        }
    }

    private function seedTrip(): void
    {
        $this->driver = $this->user('driver-lifecycle@example.com');
        $vehicle = new Vehicle();
        $vehicle->setOwner($this->driver);
        $vehicle->setBrand('Peugeot');
        $vehicle->setModel('308');
        $vehicle->setPlate('DD-444-DD');
        $vehicle->setSeats(4);
        $this->em->persist($vehicle);

        $marrakech = $this->city('Marrakech-D', 31.629472, -7.981084);
        $essaouira = $this->city('Essaouira-D', 31.508492, -9.759535);
        $agadir = $this->city('Agadir-D', 30.427755, -9.598107);
        $this->em->flush();

        $creation = new TripCreationService(
            new TripPreviewService(
                new FakeOsrmClient(new RoutePlan(300_000, [200_000, 100_000], null, false)),
                new InMemoryCache()
            ),
            $this->em,
            new TripLifecycleService($this->em)
        );
        $this->trip = $creation->create(
            driver: $this->driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [$essaouira],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 14:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 2,
            pricePerSeat: '240.00'
        );
        $this->em->clear();
        $this->trip = $this->em->find(Trip::class, $this->trip->getId());
    }

    private function user(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Test');
            $user->setLastName('User');
            $user->setPassword('x');
            $this->em->persist($user);
            $this->em->flush();
        }

        return $user;
    }

    private function city(string $name, float $latitude, float $longitude): City
    {
        $city = $this->em->getRepository(City::class)->findOneBy(['name' => $name]);
        if ($city === null) {
            $city = new City();
            $city->setName($name);
            $city->setLatitude((string) $latitude);
            $city->setLongitude((string) $longitude);
            $this->em->persist($city);
            $this->em->flush();
        }

        return $city;
    }
}
