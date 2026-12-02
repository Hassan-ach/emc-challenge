<?php

declare(strict_types=1);

namespace App\Tests\Service\Booking;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Payment;
use App\Entity\PaymentStatus;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripLifecycleService;
use App\Service\Trip\TripCreationService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class BookingServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private BookingService $service;

    private Trip $trip;

    private User $driver;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->ensureSettings();
        $this->seedTrip();
        $this->service = new BookingService($this->em);
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        self::ensureKernelShutdown();
    }

    public function testBooksAConfirmedBookingWithPaidPaymentInOneGo(): void
    {
        $passenger = $this->passenger('rider@example.com');

        $booking = $this->service->book(
            passenger: $passenger,
            trip: $this->trip,
            fromPosition: 0,
            toPosition: 2,
            seats: 2,
            now: new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'))
        );

        self::assertSame(Booking::class, $booking::class);
        self::assertSame(2, $booking->getSeats());
        self::assertSame('240.00', $booking->getPrice());
        self::assertSame('confirmed', $booking->getStatus()->value);

        $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
        self::assertNotNull($payment);
        self::assertSame('480.00', $payment->getAmount());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertNotNull($payment->getPaidAt());
        self::assertNull($payment->getRefundAmount());
    }

    public function testFirstStatementInsideTheTransactionIsTheLockOnTheTripRow(): void
    {
        $collector = self::getContainer()->get('App\Testing\SqlCollectorMiddleware.default');

        $passenger = $this->passenger('rider2@example.com');
        $collector->reset();
        $this->service->book(
            passenger: $passenger,
            trip: $this->trip,
            fromPosition: 0,
            toPosition: 1,
            seats: 1,
            now: new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'))
        );

        self::assertStringContainsString('FOR UPDATE', $collector->statements[0]);
        self::assertStringContainsString('FROM trip', $collector->statements[0]);
    }

    public function testCanJoinAnIntermediateStopAfterTheTripDeparted(): void
    {
        $rider = $this->passenger('rider-mid@example.com');

        $late = $this->service->book(
            $rider,
            $this->trip,
            1,
            2,
            1,
            now: new \DateTimeImmutable('2026-12-03 09:00:00', new \DateTimeZone('UTC'))
        );
        self::assertSame('80.00', $late->getPrice());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('error.booking.boarding_closed');

        $this->service->book(
            $rider,
            $this->trip,
            1,
            2,
            1,
            now: new \DateTimeImmutable('2026-12-03 12:00:01', new \DateTimeZone('UTC'))
        );
    }

    public function testTwoPassengersMayOverlapWhenSeatsRemain(): void
    {
        $rider1 = $this->passenger('rider-share1@example.com');
        $rider2 = $this->passenger('rider-share2@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));

        $this->service->book($rider1, $this->trip, 0, 1, 1, $now);
        $second = $this->service->book($rider2, $this->trip, 0, 1, 1, $now);

        self::assertSame('160.00', $second->getPrice());
    }

    public function testDriverCannotBookTheirOwnTrip(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('error.booking.own_trip');

        $this->service->book(
            passenger: $this->driver,
            trip: $this->trip,
            fromPosition: 0,
            toPosition: 1,
            seats: 1,
            now: new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'))
        );
    }

    public function testSeatsOutsideTheOneToFourRangeAreRefused(): void
    {
        $passenger = $this->passenger('rider3@example.com');

        $this->expectException(\InvalidArgumentException::class);

        $this->service->book(
            passenger: $passenger,
            trip: $this->trip,
            fromPosition: 0,
            toPosition: 1,
            seats: 5,
            now: new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'))
        );
    }

    public function testBookingClosesAtTheBoardingTimeOfTheDepartureStop(): void
    {
        $passenger = $this->passenger('rider4@example.com');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('error.booking.boarding_closed');

        $this->service->book(
            passenger: $passenger,
            trip: $this->trip,
            fromPosition: 0,
            toPosition: 1,
            seats: 1,
            now: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC'))
        );
    }

    public function testOccupiedSegmentsRefuseTheBookingButFreeSegmentsAllowResale(): void
    {
        $rider1 = $this->passenger('rider5@example.com');
        $rider2 = $this->passenger('rider6@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));

        $first = $this->service->book($rider1, $this->trip, 0, 1, 2, $now);
        self::assertSame(2, $first->getSeats());

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('error.booking.no_seats');

        $this->service->book($rider2, $this->trip, 0, 1, 1, $now);
    }

    public function testSeatIsResoldOnTheNextSegment(): void
    {
        $rider1 = $this->passenger('rider7@example.com');
        $rider2 = $this->passenger('rider8@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));

        $this->service->book($rider1, $this->trip, 0, 1, 2, $now);
        $second = $this->service->book($rider2, $this->trip, 1, 2, 2, $now);

        self::assertSame('80.00', $second->getPrice());
    }

    public function testAPassengerCannotHoldTwoOverlappingBookings(): void
    {
        $rider = $this->passenger('rider9@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));

        $this->service->book($rider, $this->trip, 0, 1, 1, $now);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('error.booking.overlapping');

        $this->service->book($rider, $this->trip, 0, 2, 1, $now);
    }

    public function testInvalidPositionsAreRefused(): void
    {
        $rider = $this->passenger('rider10@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));

        $this->expectException(\InvalidArgumentException::class);
        $this->service->book($rider, $this->trip, 2, 0, 1, $now);
    }

    public function testPositionsBeyondTheStopChainAreRefused(): void
    {
        $rider = $this->passenger('rider11@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('error.booking.positions');
        $this->service->book($rider, $this->trip, 0, 3, 1, $now);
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
        $this->driver = $this->user('driver-booking@example.com');
        $vehicle = new Vehicle();
        $vehicle->setOwner($this->driver);
        $vehicle->setBrand('Renault');
        $vehicle->setModel('Kangoo');
        $vehicle->setPlate('BB-222-BB');
        $vehicle->setSeats(5);
        $this->em->persist($vehicle);

        $marrakech = $this->city('Marrakech-B', 31.629472, -7.981084);
        $essaouira = $this->city('Essaouira-B', 31.508492, -9.759535);
        $agadir = $this->city('Agadir-B', 30.427755, -9.598107);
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

    private function passenger(string $email): User
    {
        return $this->user($email);
    }

    private function user(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Test');
            $user->setLastName('Rider');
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
