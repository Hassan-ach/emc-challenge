<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripLifecycleService;
use App\Service\Trip\TripCreationService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Process\Process;

#[SkipDatabaseRollback]
class AttemptBookingCommandRaceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->resetDatabase();
    }

    protected function tearDown(): void
    {
        try {
            $this->resetDatabase();
        } finally {
            self::ensureKernelShutdown();
        }
    }

    public function testExactlyOneOfTwoSimultaneousBookingsWinsTheLastSeat(): void
    {
        $trip = $this->seedTripWithOneFreeSeat();
        $riders = [
            $this->passenger('racer1@example.com')->getEmail(),
            $this->passenger('racer2@example.com')->getEmail(),
        ];

        $projectDir = $this->getProjectDir();
        $processes = array_map(
            fn (string $email): Process => new Process([
                'php', 'bin/console', 'app:booking:attempt',
                '--trip-id', (string) $trip->getId(),
                '--email', $email,
                '--from', '0',
                '--to', '1',
                '--seats', '1',
                '--no-interaction',
            ], $projectDir, ['APP_ENV' => 'test']),
            $riders
        );
        foreach ($processes as $process) {
            $process->start();
        }
        foreach ($processes as $process) {
            $process->setTimeout(60);
            $process->wait();
        }

        $bookings = $this->em->getRepository(Booking::class)->count(['trip' => $trip]);
        self::assertSame(1, $bookings, 'Exactly one booking must survive the race');

        $losers = array_filter($processes, fn (Process $p): bool => $p->getExitCode() !== 0);
        self::assertCount(1, $losers);
        self::assertStringContainsString('Refused', (array_values($losers)[0])->getErrorOutput(), 'The loser must lose cleanly, not crash');

        $winners = array_filter($processes, fn (Process $p): bool => $p->getExitCode() === 0);
        self::assertCount(1, $winners, 'Exactly one process must succeed. Outputs: '.implode(' | ', array_map(fn ($p) => $p->getOutput(), $processes)));
    }

    private function resetDatabase(): void
    {
        $process = new Process(
            ['php', 'bin/console', 'doctrine:fixtures:load', '--env=test', '--no-interaction'],
            $this->getProjectDir()
        );
        $process->run();
    }


    private function seedTripWithOneFreeSeat(): Trip
    {
        $driver = $this->passenger('race-driver@example.com');
        $vehicle = new Vehicle();
        $vehicle->setOwner($driver);
        $vehicle->setBrand('Fiat');
        $vehicle->setModel('Panda');
        $vehicle->setPlate('EE-555-EE');
        $vehicle->setSeats(2);
        $this->em->persist($vehicle);

        $marrakech = $this->city('Marrakech-R', 31.629472, -7.981084);
        $essaouira = $this->city('Essaouira-R', 31.508492, -9.759535);
        $this->em->flush();

        $creation = new TripCreationService(
            new TripPreviewService(
                new FakeOsrmClient(new RoutePlan(200_000, [200_000], null, false)),
                new InMemoryCache()
            ),
            $this->em,
            new TripLifecycleService($this->em)
            );
        $trip = $creation->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $marrakech,
            arrivalCity: $essaouira,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-10 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-10 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '80.00'
        );
        $this->em->clear();

        return $this->em->find(Trip::class, $trip->getId());
    }

    private function passenger(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Race');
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

    private function getProjectDir(): string
    {
        return dirname(__DIR__, 2);
    }
}
