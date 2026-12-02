<?php

declare(strict_types=1);

namespace App\Tests\Service\Booking;

use App\Entity\Booking;
use App\Entity\Admin;
use App\Entity\CancelledBy;
use App\Entity\City;
use App\Entity\Payment;
use App\Entity\PaymentStatus;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Booking\CancellationService;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripLifecycleService;
use App\Service\Trip\TripCreationService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class CancellationServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private BookingService $bookingService;

    private CancellationService $service;

    private Trip $trip;

    private User $driver;

    private Admin $admin;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->ensureSettings();
        $this->seedTrip();
        $this->bookingService = new BookingService($this->em);
        $this->service = new CancellationService($this->em);
        $this->admin = new Admin();
        $this->admin->setEmail('admin-cancel@example.com');
        $this->admin->setDisplayName('Test Admin');
        $this->admin->setPassword('x');
        $this->em->persist($this->admin);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        self::ensureKernelShutdown();
    }

    public function testCancellingMoreThan24hBeforeBoardingRefundsEverything(): void
    {
        $booking = $this->bookOne();

        $this->service->cancelByPassenger(
            $booking,
            $booking->getPassenger(),
            now: new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('UTC'))
        );

        self::assertSame('cancelled', $booking->getStatus()->value);
        self::assertSame(CancelledBy::Passenger, $booking->getCancelledBy());
        $payment = $this->paymentOf($booking);
        self::assertSame('480.00', $payment->getRefundAmount());
        self::assertSame(PaymentStatus::Refunded, $payment->getStatus());
        self::assertNotNull($payment->getRefundedAt());
    }

    public function testCancellingExactly24hBeforeBoardingRefundsHalf(): void
    {
        $booking = $this->bookOne();

        $this->service->cancelByPassenger(
            $booking,
            $booking->getPassenger(),
            now: new \DateTimeImmutable('2026-12-02 08:00:00', new \DateTimeZone('UTC'))
        );

        $payment = $this->paymentOf($booking);
        self::assertSame('240.00', $payment->getRefundAmount());
        self::assertSame(PaymentStatus::Refunded, $payment->getStatus());
    }

    public function testCancellingExactly2hBeforeBoardingRefundsNothing(): void
    {
        $booking = $this->bookOne();

        $this->service->cancelByPassenger(
            $booking,
            $booking->getPassenger(),
            now: new \DateTimeImmutable('2026-12-03 06:00:00', new \DateTimeZone('UTC'))
        );

        $payment = $this->paymentOf($booking);
        self::assertSame('0.00', $payment->getRefundAmount());
        self::assertSame(PaymentStatus::Paid, $payment->getStatus());
        self::assertNull($payment->getRefundedAt());
        self::assertSame('cancelled', $booking->getStatus()->value);
    }

    public function testRefundTierBoundariesJustEitherSideOfThe24hMark(): void
    {
        $booking1 = $this->bookOne();
        $this->service->cancelByPassenger(
            $booking1,
            $booking1->getPassenger(),
            now: new \DateTimeImmutable('2026-12-02 07:59:59', new \DateTimeZone('UTC'))
        );
        self::assertSame('480.00', $this->paymentOf($booking1)->getRefundAmount());

        $booking2 = $this->bookOne();
        $this->service->cancelByPassenger(
            $booking2,
            $booking2->getPassenger(),
            now: new \DateTimeImmutable('2026-12-02 08:00:01', new \DateTimeZone('UTC'))
        );
        self::assertSame('240.00', $this->paymentOf($booking2)->getRefundAmount());
    }

    public function testRefundTierBoundariesJustEitherSideOfTheTwoHourMark(): void
    {
        $booking1 = $this->bookOne();
        $this->service->cancelByPassenger(
            $booking1,
            $booking1->getPassenger(),
            now: new \DateTimeImmutable('2026-12-03 05:59:59', new \DateTimeZone('UTC'))
        );
        self::assertSame('240.00', $this->paymentOf($booking1)->getRefundAmount());

        $booking2 = $this->bookOne();
        $this->service->cancelByPassenger(
            $booking2,
            $booking2->getPassenger(),
            now: new \DateTimeImmutable('2026-12-03 06:00:01', new \DateTimeZone('UTC'))
        );
        self::assertSame('0.00', $this->paymentOf($booking2)->getRefundAmount());
    }

    public function testCannotCancelTwice(): void
    {
        $booking = $this->bookOne();
        $this->service->cancelByPassenger(
            $booking,
            $booking->getPassenger(),
            now: new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'))
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('already cancelled');

        $this->service->cancelByPassenger(
            $booking,
            $booking->getPassenger(),
            now: new \DateTimeImmutable('2026-12-02 13:00:00', new \DateTimeZone('UTC'))
        );
    }

    public function testDriverCancelsTheWholeTripAndRefundsEveryBookingInFull(): void
    {
        $rider1 = $this->passenger('rider-c1@example.com');
        $rider2 = $this->passenger('rider-c2@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));
        $booking1 = $this->bookingService->book($rider1, $this->trip, 0, 1, 1, $now);
        $booking2 = $this->bookingService->book($rider2, $this->trip, 1, 2, 2, $now);

        $this->service->cancelTrip($this->trip, $this->driver, $now);

        self::assertSame('cancelled', $this->trip->getStatus()->value);
        self::assertSame('cancelled', $booking1->getStatus()->value);
        self::assertSame(CancelledBy::Driver, $booking1->getCancelledBy());
        self::assertSame('160.00', $this->paymentOf($booking1)->getRefundAmount());
        self::assertSame('cancelled', $booking2->getStatus()->value);
        self::assertSame('160.00', $this->paymentOf($booking2)->getRefundAmount());
    }

    public function testAdminCancelsThroughTheSamePath(): void
    {
        $rider = $this->passenger('rider-c3@example.com');
        $now = new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'));
        $booking = $this->bookingService->book($rider, $this->trip, 0, 2, 1, $now);

        $this->service->cancelTrip($this->trip, $this->admin, $now);

        self::assertSame(CancelledBy::Admin, $booking->getCancelledBy());
        self::assertSame('240.00', $this->paymentOf($booking)->getRefundAmount());
    }

    public function testACancelledCompletedTripIsRefused(): void
    {
        $lifecycle = new \App\Service\Trip\TripLifecycleService($this->em);
        $lifecycle->complete($this->trip, $this->driver, new \DateTimeImmutable('2026-12-03 15:00:00', new \DateTimeZone('UTC')));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('completed');

        $this->service->cancelTrip($this->trip, $this->driver);
    }

    public function testOnlyThePassengerOfTheBookingCanCancelIt(): void
    {
        $booking = $this->bookOne();
        $stranger = $this->passenger('stranger@example.com');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only the passenger');

        $this->service->cancelByPassenger($booking, $stranger);
    }

    public function testOnlyTheTripOwnerOrAnAdminCanCancelTheTrip(): void
    {
        $stranger = $this->passenger('stranger-driver@example.com');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('owner or an administrator');

        $this->service->cancelTrip($this->trip, $stranger);
    }

    private function bookOne(): Booking
    {
        $rider = $this->passenger('rider-cancel@example.com');

        return $this->bookingService->book(
            $rider,
            $this->trip,
            0,
            2,
            2,
            new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('UTC'))
        );
    }

    private function paymentOf(Booking $booking): Payment
    {
        $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
        self::assertNotNull($payment);

        return $payment;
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
        $this->driver = $this->user('driver-cancel@example.com');
        $vehicle = new Vehicle();
        $vehicle->setOwner($this->driver);
        $vehicle->setBrand('Renault');
        $vehicle->setModel('Kangoo');
        $vehicle->setPlate('CC-333-CC');
        $vehicle->setSeats(5);
        $this->em->persist($vehicle);

        $marrakech = $this->city('Marrakech-C', 31.629472, -7.981084);
        $essaouira = $this->city('Essaouira-C', 31.508492, -9.759535);
        $agadir = $this->city('Agadir-C', 30.427755, -9.598107);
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
            seatsOffered: 3,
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
