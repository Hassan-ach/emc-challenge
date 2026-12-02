<?php

declare(strict_types=1);

namespace App\Tests\Service\Trip;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Routing\OsrmClientInterface;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\PriceDistribution;
use App\Service\Trip\TripCreationService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

class TripCreationServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;


    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->ensureSettings();
    }

    private function ensureSettings(): void
    {
        if ($this->em->find(\App\Entity\PlatformSetting::class, 1) === null) {
            $this->em->persist(\App\Entity\PlatformSetting::defaults());
            $this->em->flush();
        }
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        self::ensureKernelShutdown();
    }

    private function serviceWith(?RoutePlan $plan): TripCreationService
    {
        $preview = new TripPreviewService(
            new FakeOsrmClient($plan),
            new InMemoryCache()
        );

        return new TripCreationService($preview, $this->em);
    }

    public function testCreatesTripWithInterpolatedStopsAndExactPriceDistribution(): void
    {
        [$driver, $vehicle, $marrakech, $essaouira, $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(300_000, [200_000, 100_000], null, false));

        $departureAt = new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC'));
        $arrivalAt = new \DateTimeImmutable('2026-12-03 14:00:00', new \DateTimeZone('UTC'));

        $trip = $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [$essaouira],
            departureAt: $departureAt,
            arrivalAt: $arrivalAt,
            seatsOffered: 3,
            pricePerSeat: '240.00'
        );

        self::assertSame(300.0, (float) $trip->getTotalKm());
        self::assertSame('240.00', $trip->getPricePerSeat());
        self::assertSame(0.8, (float) $trip->getPricePerKm());
        self::assertSame(3, $trip->getSeatsOffered());
        self::assertSame('published', $trip->getStatus()->value);
        self::assertFalse($trip->isDistanceEstimated());
        self::assertSame(0, $trip->getDepartureAt()->getTimestamp() - $departureAt->getTimestamp());

        $stops = $trip->getStops()->toArray();
        self::assertCount(3, $stops);
        self::assertSame(0, $stops[0]->getPosition());
        self::assertSame(1, $stops[1]->getPosition());
        self::assertSame(2, $stops[2]->getPosition());
        self::assertSame('Marrakech', $stops[0]->getCity()->getName());
        self::assertSame('Essaouira', $stops[1]->getCity()->getName());
        self::assertSame('Agadir', $stops[2]->getCity()->getName());

        self::assertSame('160.00', $stops[0]->getLegToNextPrice());
        self::assertSame('80.00', $stops[1]->getLegToNextPrice());
        self::assertNull($stops[2]->getLegToNextPrice());
        self::assertSame(200.0, (float) $stops[0]->getLegToNextKm());
        self::assertNull($stops[2]->getLegToNextKm());

        $firstLegSeconds = $stops[1]->getScheduledAt()->getTimestamp() - $departureAt->getTimestamp();
        self::assertSame((int) round(6 * 3600 * 200 / 300), $firstLegSeconds);
        self::assertSame($arrivalAt->getTimestamp(), $stops[2]->getScheduledAt()->getTimestamp());

        $this->em->refresh($trip);
        self::assertSame(1, count($this->em->getRepository(Trip::class)->findAll()));
    }

    public function testLastLegAbsorbsRoundingSoLegPricesSumExactly(): void
    {
        $prices = PriceDistribution::distribute(totalCents: 1000, legKmMeters: [1000, 1000, 1000]);
        self::assertSame([333, 333, 334], $prices);
        self::assertSame(1000, array_sum($prices));
    }

    public function testEditRebuildsTheStopChainAndReDerivesThePrices(): void
    {
        [$driver, $vehicle, $marrakech, $essaouira, $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(300_000, [200_000, 100_000], null, false));

        $trip = $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [$essaouira],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 14:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 3,
            pricePerSeat: '240.00'
        );

        $edited = $this->serviceWith(new RoutePlan(100_000, [100_000], null, false))->edit(
            trip: $trip,
            actor: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-04 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 2,
            pricePerSeat: '100.00'
        );

        self::assertSame(100.0, (float) $edited->getTotalKm());
        self::assertSame('100.00', $edited->getPricePerSeat());
        self::assertSame(2, $edited->getSeatsOffered());
        self::assertSame('2026-12-04 09:00:00', $edited->getDepartureAt()->format('Y-m-d H:i:s'));
        self::assertSame(1.0, (float) $edited->getPricePerKm());

        $stops = $edited->getStops()->toArray();
        self::assertCount(2, $stops);
        self::assertSame('Marrakech', $stops[0]->getCity()->getName());
        self::assertSame('Agadir', $stops[1]->getCity()->getName());
        self::assertSame('100.00', $stops[0]->getLegToNextPrice());
        self::assertNull($stops[1]->getLegToNextPrice());
    }

    public function testEditRefusesATripWithBookings(): void
    {
        [$driver, $vehicle, $marrakech, , $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(200_000, [200_000], null, false));
        $trip = $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '120.00'
        );

        $passenger = $this->user('edition-passenger@example.com');
        $booking = new \App\Entity\Booking();
        $booking->setTrip($trip);
        $booking->setPassenger($passenger);
        $booking->setFromPosition(0);
        $booking->setToPosition(1);
        $booking->setSeats(1);
        $booking->setPrice($trip->getPricePerSeat());
        $this->em->persist($booking);
        $this->em->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('A trip with at least one reservation is immutable');
        $this->serviceWith(new RoutePlan(200_000, [200_000], null, false))->edit(
            trip: $trip,
            actor: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-04 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-04 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '120.00'
        );
    }

    public function testEditRefusesANonOwner(): void
    {
        [$driver, $vehicle, $marrakech, , $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(200_000, [200_000], null, false));
        $trip = $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '120.00'
        );

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only the trip owner can edit it');
        $this->serviceWith(new RoutePlan(200_000, [200_000], null, false))->edit(
            trip: $trip,
            actor: $this->user('edition-outsider@example.com'),
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-04 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-04 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '120.00'
        );
    }

    public function testEditRefusesACancelledTrip(): void
    {
        [$driver, $vehicle, $marrakech, , $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(200_000, [200_000], null, false));
        $trip = $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '120.00'
        );
        $trip->setStatus(\App\Entity\TripStatus::Cancelled);
        $this->em->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('A cancelled trip is republished, not edited');
        $this->serviceWith(new RoutePlan(200_000, [200_000], null, false))->edit(
            trip: $trip,
            actor: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-04 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-04 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '120.00'
        );
    }

    public function testPriceOutsideCorridorIsRefusedWithConcreteRange(): void
    {
        [$driver, $vehicle, $marrakech, , $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(400_000, [400_000], null, false));

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('between 100.00 and 480.00 MAD');

        $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 14:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 2,
            pricePerSeat: '600.00'
        );
    }

    public function testDepartureAndArrivalCitiesMustDiffer(): void
    {
        [$driver, $vehicle, $marrakech, , ] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(100_000, [100_000], null, false));

        $this->expectException(\InvalidArgumentException::class);

        $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $marrakech,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 10:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 2,
            pricePerSeat: '50.00'
        );
    }

    public function testDuplicateIntermediateCityIsRefused(): void
    {
        [$driver, $vehicle, $marrakech, $essaouira, $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(300_000, [150_000, 150_000], null, false));

        $this->expectException(\InvalidArgumentException::class);

        $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [$essaouira, $essaouira],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 14:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 2,
            pricePerSeat: '120.00'
        );
    }

    public function testSeatsOfferedCannotExceedVehicleCapacity(): void
    {
        [$driver, $vehicle, $marrakech, , $agadir] = $this->fixtures();
        $service = $this->serviceWith(new RoutePlan(200_000, [200_000], null, false));

        $this->expectException(\InvalidArgumentException::class);

        $service->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 10:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 5,
            pricePerSeat: '80.00'
        );
    }

    public function testVehicleMustBelongToTheDriver(): void
    {
        [$driver, , $marrakech, , $agadir] = $this->fixtures();
        $other = $this->user('other@example.com');
        $foreignVehicle = $this->vehicle($other, 'AB-123-XC', 4);
        $this->em->persist($foreignVehicle);
        $this->em->flush();
        $service = $this->serviceWith(new RoutePlan(200_000, [200_000], null, false));

        $this->expectException(\InvalidArgumentException::class);

        $service->create(
            driver: $driver,
            vehicle: $foreignVehicle,
            departureCity: $marrakech,
            arrivalCity: $agadir,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-03 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-03 10:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 2,
            pricePerSeat: '80.00'
        );
    }

    /** @return array{0: User, 1: Vehicle, 2: City, 3: City, 4: City} */
    private function fixtures(): array
    {
        $driver = $this->user('driver-create@example.com');
        $vehicle = $this->vehicle($driver, 'AA-111-AA', 5);
        $marrakech = $this->city('Marrakech', 31.629472, -7.981084);
        $essaouira = $this->city('Essaouira', 31.508492, -9.759535);
        $agadir = $this->city('Agadir', 30.427755, -9.598107);

        return [$driver, $vehicle, $marrakech, $essaouira, $agadir];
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

    private function user(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Test');
            $user->setLastName('Driver');
            $user->setPassword('x');
            $this->em->persist($user);
            $this->em->flush();
        }

        return $user;
    }

    private function vehicle(User $owner, string $plate, int $seats): Vehicle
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
