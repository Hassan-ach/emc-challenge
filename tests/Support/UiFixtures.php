<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\Admin;
use App\Entity\Booking;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripCreationService;
use App\Service\Trip\TripLifecycleService;
use Doctrine\ORM\EntityManagerInterface;

final class UiFixtures
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function ensureSettings(): PlatformSetting
    {
        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting === null) {
            $setting = PlatformSetting::defaults();
            $this->em->persist($setting);
            $this->em->flush();
        }

        return $setting;
    }

    public function city(string $name, float $latitude, float $longitude, ?string $region = null): City
    {
        $city = $this->em->getRepository(City::class)->findOneBy(['name' => $name]);
        if ($city !== null) {
            return $city;
        }

        $city = new City();
        $city->setName($name);
        $city->setRegion($region);
        $city->setLatitude((string) $latitude);
        $city->setLongitude((string) $longitude);
        $this->em->persist($city);
        $this->em->flush();

        return $city;
    }

    public function user(string $email, string $plainPassword = 'secret-pass-123', string $firstName = 'Test', string $lastName = 'User'): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user !== null) {
            return $user;
        }

        $user = new User();
        $user->setEmail($email);
        $user->setFirstName($firstName);
        $user->setLastName($lastName);
        $user->setPassword(password_hash($plainPassword, PASSWORD_BCRYPT));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    public function admin(string $email, string $plainPassword = 'admin-pass-123'): Admin
    {
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['email' => $email]);
        if ($admin !== null) {
            return $admin;
        }

        $admin = new Admin();
        $admin->setEmail($email);
        $admin->setDisplayName('Opérateur');
        $admin->setPassword(password_hash($plainPassword, PASSWORD_BCRYPT));
        $this->em->persist($admin);
        $this->em->flush();

        return $admin;
    }

    public function vehicle(User $owner, string $plate, int $seats = 4): Vehicle
    {
        $vehicle = $this->em->getRepository(Vehicle::class)->findOneBy(['plate' => $plate]);
        if ($vehicle !== null) {
            return $vehicle;
        }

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

    /**
     * @param list<City> $intermediate
     */
    public function trip(
        User $driver,
        Vehicle $vehicle,
        City $from,
        City $to,
        array $intermediate,
        \DateTimeImmutable $departureAt,
        \DateTimeImmutable $arrivalAt,
        int $seatsOffered = 3,
        string $pricePerSeat = '240.00',
    ): Trip {
        $this->ensureSettings();
        $legCount = count($intermediate) + 1;
        $legMeters = array_fill(0, $legCount, (int) round(300_000 / $legCount));
        $creation = new TripCreationService(
            new TripPreviewService(
                new FakeOsrmClient(new RoutePlan(
                    array_sum($legMeters),
                    $legMeters,
                    [
                        'type' => 'LineString',
                        'coordinates' => array_map(
                            static fn (City $city): array => [
                                (float) $city->getLongitude(),
                                (float) $city->getLatitude(),
                            ],
                            [$from, ...$intermediate, $to]
                        ),
                    ],
                    false
                )),
                new InMemoryCache()
            ),
            $this->em,
            new TripLifecycleService($this->em)
        );

        return $creation->create(
            $driver,
            $vehicle,
            $from,
            $to,
            $intermediate,
            $departureAt,
            $arrivalAt,
            $seatsOffered,
            $pricePerSeat
        );
    }

    public function book(
        User $passenger,
        Trip $trip,
        int $fromPosition,
        int $toPosition,
        int $seats,
        \DateTimeImmutable $now,
    ): Booking {
        return (new BookingService($this->em))->book(
            $passenger,
            $trip,
            $fromPosition,
            $toPosition,
            $seats,
            $now
        );
    }
}
