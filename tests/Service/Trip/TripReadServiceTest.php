<?php

declare(strict_types=1);

namespace App\Tests\Service\Trip;

use App\Entity\City;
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
use App\Service\Money\Cents;
use App\Service\Trip\TripReadService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TripReadServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private TripReadService $service;
    private TripCreationService $creation;
    private BookingService $bookingService;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->service = new TripReadService($this->em);
        $this->bookingService = $container->get(BookingService::class);
        $this->seedSettings();
        $this->creation = new TripCreationService(
            new TripPreviewService(
                new FakeOsrmClient(new RoutePlan(200_000, [200_000], null, false)),
                new InMemoryCache()
            ),
            $this->em,
            new TripLifecycleService($this->em)
        );
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        self::ensureKernelShutdown();
    }

    public function testListsTheTripsDrivenByADriverOrderedByDepartureDescending(): void
    {
        $driver = $this->user('reads-driver@example.com');
        $vehicle = $this->vehicle($driver, 'EE-111-EE');
        $late = $this->createTrip($driver, $vehicle, '2026-12-10 14:00:00', 'late');
        $early = $this->createTrip($driver, $vehicle, '2026-12-10 08:00:00', 'early');

        $trips = $this->service->tripsDrivenBy($driver);

        self::assertCount(2, $trips);
        self::assertSame($late->getId(), $trips[0]->getId());
        self::assertSame($early->getId(), $trips[1]->getId());
    }

    public function testTripsDrivenByExcludesOtherDrivers(): void
    {
        $driver = $this->user('reads-driver2@example.com');
        $vehicle = $this->vehicle($driver, 'EE-222-EE');
        $this->createTrip($driver, $vehicle, '2026-12-10 08:00:00', 'mine');

        $stranger = $this->user('reads-stranger@example.com');

        self::assertSame([], $this->service->tripsDrivenBy($stranger));
    }

    public function testListsTheBookingsOfAPassengerOrderedByTripDepartureDescending(): void
    {
        $driver = $this->user('reads-driver3@example.com');
        $vehicle = $this->vehicle($driver, 'EE-333-EE');
        $lateTrip = $this->createTrip($driver, $vehicle, '2026-12-10 14:00:00', 'late-b');
        $earlyTrip = $this->createTrip($driver, $vehicle, '2026-12-10 08:00:00', 'early-b');
        $passenger = $this->user('reads-passenger@example.com');
        $now = new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('UTC'));
        $this->bookingService->book($passenger, $lateTrip, 0, 1, 1, $now);
        $this->bookingService->book($passenger, $earlyTrip, 0, 1, 1, $now);

        $bookings = $this->service->bookingsOf($passenger);

        self::assertCount(2, $bookings);
        self::assertSame($lateTrip->getId(), $bookings[0]->getTrip()->getId());
        self::assertSame($earlyTrip->getId(), $bookings[1]->getTrip()->getId());
    }

    public function testBookingsOfExcludesCancelledBookings(): void
    {
        $driver = $this->user('reads-driver4@example.com');
        $vehicle = $this->vehicle($driver, 'EE-444-EE');
        $trip = $this->createTrip($driver, $vehicle, '2026-12-10 08:00:00', 'cancelled');
        $passenger = $this->user('reads-passenger2@example.com');
        $booking = $this->bookingService->book(
            $passenger,
            $trip,
            0,
            1,
            1,
            new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('UTC'))
        );

        (new CancellationService($this->em))->cancelByPassenger(
            $booking,
            $passenger,
            new \DateTimeImmutable('2026-12-05 12:00:00', new \DateTimeZone('UTC'))
        );

        self::assertSame([], $this->service->bookingsOf($passenger));
    }

    public function testBookingPanelDataMatchesPortionPriceAndSeatsAvailable(): void
    {
        $driver = $this->user('reads-driver-panel@example.com');
        $vehicle = $this->vehicle($driver, 'EE-666-EE', 4);
        $trip = $this->createTrip($driver, $vehicle, '2026-12-10 08:00:00', 'panel', null, 2);
        $rider = $this->user('reads-rider-panel@example.com');
        $now = new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('UTC'));
        $this->bookingService->book($rider, $trip, 0, 1, 1, $now);

        $panel = $this->service->bookingPanelData($trip);

        self::assertSame($this->service->portionPrice($trip, 0, 1), Cents::toDecimal($this->panelPortionCents($panel, 0, 1)));
        self::assertSame($this->service->seatsAvailable($trip, 0, 1), $this->panelSeatsAvailable($panel, 0, 1));
        self::assertSame(1, $this->service->seatsAvailable($trip, 0, 1));
    }

    public function testListsTheConfirmedBookingsOfATripWithTheirPassengers(): void
    {
        $driver = $this->user('reads-driver5@example.com');
        $vehicle = $this->vehicle($driver, 'EE-555-EE', 4);
        $trip = $this->createTrip($driver, $vehicle, '2026-12-10 08:00:00', 'manifest', 'Safi-RD');
        $first = $this->user('reads-rider1@example.com');
        $second = $this->user('reads-rider2@example.com');
        $now = new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('UTC'));
        $this->bookingService->book($first, $trip, 0, 1, 1, $now);
        $this->bookingService->book($second, $trip, 1, 2, 1, $now);

        $bookings = $this->service->confirmedBookingsFor($trip);

        self::assertCount(2, $bookings);
        self::assertSame($first->getId(), $bookings[0]->getPassenger()->getId());
        self::assertSame($second->getId(), $bookings[1]->getPassenger()->getId());
        self::assertSame(0, $bookings[0]->getFromPosition());
        self::assertSame(1, $bookings[1]->getFromPosition());
    }

    /**
     * @param array{legCents: array<int, int>, stopCount: int, seatsOffered: int, segmentUsed: list<int>} $panel
     */
    private function panelPortionCents(array $panel, int $from, int $to): int
    {
        if ($from >= $to) {
            return 0;
        }
        $cents = 0;
        for ($position = $from; $position < $to; ++$position) {
            $cents += $panel['legCents'][$position] ?? 0;
        }

        return $cents;
    }

    /**
     * @param array{legCents: array<int, int>, stopCount: int, seatsOffered: int, segmentUsed: list<int>} $panel
     */
    private function panelSeatsAvailable(array $panel, int $from, int $to): int
    {
        if ($from >= $to) {
            return 0;
        }
        $peak = 0;
        for ($segment = $from; $segment < $to; ++$segment) {
            $peak = max($peak, $panel['segmentUsed'][$segment] ?? 0);
        }

        return max(0, $panel['seatsOffered'] - $peak);
    }

    private function seedSettings(): void
    {
        if ($this->em->find(PlatformSetting::class, 1) === null) {
            $this->em->persist(PlatformSetting::defaults());
            $this->em->flush();
        }
    }

    private function createTrip(
        User $driver,
        Vehicle $vehicle,
        string $departureAt,
        string $seed,
        ?string $intermediate = null,
        int $seatsOffered = 1,
    ): Trip {
        return $this->creation->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $this->city('Marrakech-RD', '31.629472', '-7.981084'),
            arrivalCity: $this->city('Agadir-RD', '30.427755', '-9.598107'),
            intermediateCities: $intermediate === null ? [] : [$this->city($intermediate)],
            departureAt: new \DateTimeImmutable($departureAt, new \DateTimeZone('UTC')),
            arrivalAt: (new \DateTimeImmutable($departureAt, new \DateTimeZone('UTC')))->modify('+3 hours'),
            seatsOffered: $seatsOffered,
            pricePerSeat: '120.00'
        );
    }

    private function city(string $name, string $latitude = '31.629472', string $longitude = '-7.981084'): City
    {
        $city = $this->em->getRepository(City::class)->findOneBy(['name' => $name]);
        if ($city === null) {
            $city = new \App\Entity\City();
            $city->setName($name);
            $city->setLatitude($latitude);
            $city->setLongitude($longitude);
            $this->em->persist($city);
            $this->em->flush();
        }

        return $city;
    }

    private function user(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Read');
            $user->setLastName('Tester');
            $user->setPassword('irrelevant');
            $this->em->persist($user);
            $this->em->flush();
        }

        return $user;
    }

    private function vehicle(User $owner, string $plate, int $seats = 4): Vehicle
    {
        $vehicle = new Vehicle();
        $vehicle->setOwner($owner);
        $vehicle->setBrand('Dacia');
        $vehicle->setModel('Logan');
        $vehicle->setPlate($plate);
        $vehicle->setSeats($seats);
        $this->em->persist($vehicle);
        $this->em->flush();

        return $vehicle;
    }
}
