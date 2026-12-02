<?php

declare(strict_types=1);

namespace App\Tests\Service\Search;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\TripStatus;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripLifecycleService;
use App\Service\Search\TripSearchService;
use App\Service\Trip\TripCreationService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class TripSearchServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private TripSearchService $search;
    private BookingService $bookingService;
    private TripCreationService $creation;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->search = new TripSearchService($this->em);
        $this->bookingService = $container->get(BookingService::class);
        $this->now = new \DateTimeImmutable('2026-12-01 12:00:00', new \DateTimeZone('UTC'));
        $this->seedSettings();

        $this->creation = new TripCreationService(
            new TripPreviewService(
                new FakeOsrmClient(new RoutePlan(200_000, [100_000, 100_000], null, false)),
                new InMemoryCache()
            ),
            $this->em,
            new TripLifecycleService($this->em)
            );
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testFindsATripServingBothStopsInTheGivenOrder(): void
    {
        $trip = $this->createTrip('Marrakech-S1', 'Safi-S1', 'Essaouira-S1', 1);

        $results = $this->search->search(
            $this->city('Marrakech-S1'),
            $this->city('Essaouira-S1'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertCount(1, $results);
        self::assertSame($trip->getId(), $results[0]->trip->getId());
        self::assertSame(0, $results[0]->fromPosition);
        self::assertSame(2, $results[0]->toPosition);
        self::assertSame(1, $results[0]->seatsAvailable);
    }

    public function testFindsAnIntermediatePortion(): void
    {
        $this->createTrip('Marrakech-S2', 'Safi-S2', 'Essaouira-S2', 1);

        $results = $this->search->search(
            $this->city('Safi-S2'),
            $this->city('Essaouira-S2'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertCount(1, $results);
        self::assertSame(1, $results[0]->fromPosition);
        self::assertSame(2, $results[0]->toPosition);
    }

    public function testReverseSearchDoesNotMatch(): void
    {
        $this->createTrip('Marrakech-S3', 'Safi-S3', 'Essaouira-S3', 1);

        $results = $this->search->search(
            $this->city('Essaouira-S3'),
            $this->city('Marrakech-S3'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertSame([], $results);
    }

    public function testHidesATripFullyBookedOnThePortion(): void
    {
        $trip = $this->createTrip('Marrakech-S4', 'Safi-S4', 'Essaouira-S4', 1);
        $passenger = $this->passenger('full-trip@example.com');
        $this->bookingService->book($passenger, $trip, 0, 2, 1, $this->now);

        $results = $this->search->search(
            $this->city('Marrakech-S4'),
            $this->city('Essaouira-S4'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertSame([], $results);
    }

    public function testSeatsAvailableReflectsTheWorstSegmentOfThePortion(): void
    {
        $trip = $this->createTrip('Marrakech-S5', 'Safi-S5', 'Essaouira-S5', 3);
        $first = $this->passenger('worst-first@example.com');
        $second = $this->passenger('worst-second@example.com');
        $this->bookingService->book($first, $trip, 0, 1, 2, $this->now);
        $this->bookingService->book($second, $trip, 1, 2, 1, $this->now);

        $results = $this->search->search(
            $this->city('Marrakech-S5'),
            $this->city('Essaouira-S5'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertCount(1, $results);
        self::assertSame(1, $results[0]->seatsAvailable);
    }

    public function testFreedSeatsOnLaterSegmentsAreResold(): void
    {
        $trip = $this->createTrip('Marrakech-S6', 'Safi-S6', 'Essaouira-S6', 3);
        $passenger = $this->passenger('resold@example.com');
        $this->bookingService->book($passenger, $trip, 0, 1, 3, $this->now);

        $results = $this->search->search(
            $this->city('Safi-S6'),
            $this->city('Essaouira-S6'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertCount(1, $results);
        self::assertSame(3, $results[0]->seatsAvailable);
    }

    public function testOnlyMatchesTheRequestedDay(): void
    {
        $this->createTrip('Marrakech-S7', 'Safi-S7', 'Essaouira-S7', 1);

        $results = $this->search->search(
            $this->city('Marrakech-S7'),
            $this->city('Essaouira-S7'),
            new \DateTimeImmutable('2026-12-11', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertSame([], $results);
    }

    public function testIncludesADepartureExactlyAtDayStart(): void
    {
        $this->createTrip('Marrakech-S12', 'Safi-S12', 'Essaouira-S12', 1, '2026-12-10 00:00:00');

        $results = $this->search->search(
            $this->city('Marrakech-S12'),
            $this->city('Essaouira-S12'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertCount(1, $results);
    }

    public function testExcludesADepartureExactlyAtDayEnd(): void
    {
        $this->createTrip('Marrakech-S13', 'Safi-S13', 'Essaouira-S13', 1, '2026-12-11 00:00:00');

        $results = $this->search->search(
            $this->city('Marrakech-S13'),
            $this->city('Essaouira-S13'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertSame([], $results);
    }

    public function testExcludesADepartureExactlyAtTheReferenceNow(): void
    {
        $this->createTrip('Marrakech-S14', 'Safi-S14', 'Essaouira-S14', 1, '2026-12-10 08:00:00');

        $results = $this->search->search(
            $this->city('Marrakech-S14'),
            $this->city('Essaouira-S14'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-10 08:00:00', new \DateTimeZone('UTC'))
        );

        self::assertSame([], $results);
    }

    public function testHidesDeparturesAlreadyInThePast(): void
    {
        $this->createTrip('Marrakech-S8', 'Safi-S8', 'Essaouira-S8', 1, '2026-12-09 08:00:00');

        $results = $this->search->search(
            $this->city('Marrakech-S8'),
            $this->city('Essaouira-S8'),
            new \DateTimeImmutable('2026-12-09'),
            new \DateTimeImmutable('2026-12-09 09:00:00', new \DateTimeZone('UTC'))
        );

        self::assertSame([], $results);
    }

    public function testHidesCancelledTrips(): void
    {
        $trip = $this->createTrip('Marrakech-S9', 'Safi-S9', 'Essaouira-S9', 1);
        $trip->setStatus(TripStatus::Cancelled);
        $this->em->flush();

        $results = $this->search->search(
            $this->city('Marrakech-S9'),
            $this->city('Essaouira-S9'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertSame([], $results);
    }

    public function testOrdersResultsByDeparture(): void
    {
        $this->createTrip('Marrakech-S10', 'Safi-S10', 'Essaouira-S10', 1, '2026-12-10 14:00:00');
        $this->createTrip('Marrakech-S10', 'Safi-S10', 'Essaouira-S10', 1, '2026-12-10 08:00:00');

        $results = $this->search->search(
            $this->city('Marrakech-S10'),
            $this->city('Essaouira-S10'),
            new \DateTimeImmutable('2026-12-10', new \DateTimeZone('UTC')),
            $this->now
        );

        self::assertCount(2, $results);
        self::assertSame('08:00', $results[0]->trip->getDepartureAt()->format('H:i'));
        self::assertSame('14:00', $results[1]->trip->getDepartureAt()->format('H:i'));
    }

    private function seedSettings(): void
    {
        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting !== null) {
            return;
        }
        $setting = new PlatformSetting();
        $setting->setSuggestedPricePerKm('0.30');
        $setting->setMinPricePerKm('0.10');
        $setting->setMaxPricePerKm('1.00');
        $setting->setTimeMarginMinutes(15);
        $setting->setAutoCompleteAfterMinutes(60);
        $setting->setUpdatedAt($this->now);
        $this->em->persist($setting);
        $this->em->flush();
    }

    private function createTrip(
        string $departure,
        string $intermediate,
        string $arrival,
        int $seatsOffered,
        string $departureAt = '2026-12-10 08:00:00',
    ): Trip {
        $driver = $this->passenger('search-driver-'.md5($departure.$departureAt).'@example.com');
        $vehicle = new Vehicle();
        $vehicle->setOwner($driver);
        $vehicle->setBrand('Renault');
        $vehicle->setModel('Clio');
        $vehicle->setPlate(strtoupper(substr(md5($departure.$departureAt), 0, 8)));
        $vehicle->setSeats($seatsOffered + 1);
        $this->em->persist($vehicle);
        $this->em->flush();

        return $this->creation->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $this->city($departure),
            arrivalCity: $this->city($arrival),
            intermediateCities: [$this->city($intermediate)],
            departureAt: new \DateTimeImmutable($departureAt, new \DateTimeZone('UTC')),
            arrivalAt: (new \DateTimeImmutable($departureAt, new \DateTimeZone('UTC')))->modify('+4 hours'),
            seatsOffered: $seatsOffered,
            pricePerSeat: '120.00'
        );
    }

    private function city(string $name): City
    {
        $city = $this->em->getRepository(City::class)->findOneBy(['name' => $name]);
        if ($city === null) {
            $city = new City();
            $city->setName($name);
            $city->setLatitude((string) (31.5 + (float) abs(hexdec(substr(md5($name), 0, 3))) / 1000));
            $city->setLongitude((string) (-9.0 - (float) abs(hexdec(substr(md5($name.$name), 0, 3))) / 1000));
            $this->em->persist($city);
            $this->em->flush();
        }

        return $city;
    }

    private function passenger(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Search');
            $user->setLastName('Tester');
            $user->setPassword('irrelevant');
            $this->em->persist($user);
            $this->em->flush();
        }

        return $user;
    }
}
