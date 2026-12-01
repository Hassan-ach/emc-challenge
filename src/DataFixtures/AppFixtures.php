<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Admin;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripCreationService;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class AppFixtures extends Fixture
{
    private ObjectManager $manager;

    public function __construct(
        private readonly TripCreationService $tripCreation,
        private readonly BookingService $bookingService,
        private readonly TripPreviewService $tripPreview,
        private readonly \Doctrine\ORM\EntityManagerInterface $em,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $this->manager = $manager;
        $cities = $this->loadCities($manager);
        $this->loadPlatformSetting($manager);
        $accounts = $this->loadAccounts($manager, $cities);

        $this->loadDemoTrips($accounts, $cities);

        $manager->flush();
    }

    /**
     * @return array<string, City>
     */
    private function loadCities(ObjectManager $manager): array
    {
        $cities = [
            'Casablanca' => ['Casablanca-Settat', 33.573110, -7.589843],
            'Rabat' => ['Rabat-Salé-Kénitra', 34.020882, -6.841650],
            'Marrakech' => ['Marrakech-Safi', 31.629472, -7.981084],
            'Agadir' => ['Souss-Massa', 30.427755, -9.598107],
            'Ouarzazate' => ['Drâa-Tafilalet', 30.918934, -6.893414],
            'Fès' => ['Fès-Meknès', 34.033126, -5.000281],
            'Tanger' => ['Tanger-Tétouan-Al Hoceïma', 35.759465, -5.833990],
            'Essaouira' => ['Marrakech-Safi', 31.508492, -9.759535],
        ];

        $byName = [];
        foreach ($cities as $name => [$region, $latitude, $longitude]) {
            $city = new City();
            $city->setName($name);
            $city->setRegion($region);
            $city->setLatitude((string) $latitude);
            $city->setLongitude((string) $longitude);
            $manager->persist($city);
            $byName[$name] = $city;
        }

        return $byName;
    }

    private function loadPlatformSetting(ObjectManager $manager): void
    {
        $manager->persist(PlatformSetting::defaults());
    }

    /**
     * @param array<string, City> $cities
     * @return array<string, User>
     */
    private function loadAccounts(ObjectManager $manager, array $cities): array
    {
        $admin = new Admin();
        $admin->setEmail('admin@covoiturage.local');
        $admin->setDisplayName('Opérateur plateforme');
        $admin->setPassword($this->hashPassword('adminpass'));
        $manager->persist($admin);

        $people = [
            'amine' => ['amine@example.com', 'Amine', 'Benali', '+212600000001'],
            'sofia' => ['sofia@example.com', 'Sofia', 'El Idrissi', '+212600000002'],
            'yassine' => ['yassine@example.com', 'Yassine', 'Tazi', '+212600000003'],
            'salma' => ['salma@example.com', 'Salma', 'Ouazzani', '+212600000004'],
        ];

        $users = [];
        foreach ($people as $key => [$email, $firstName, $lastName, $phone]) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName($firstName);
            $user->setLastName($lastName);
            $user->setPhone($phone);
            $user->setPassword($this->hashPassword('userpass'));
            $manager->persist($user);
            $users[$key] = $user;
        }

        return $users;
    }

    /**
     * @param array<string, User> $users
     * @param array<string, City> $cities
     */
    private function loadDemoTrips(array $users, array $cities): void
    {
        $manager = $this->manager;

        $amineVehicle = new Vehicle();
        $amineVehicle->setOwner($users['amine']);
        $amineVehicle->setBrand('Dacia');
        $amineVehicle->setModel('Logan');
        $amineVehicle->setPlate('12345-A-6');
        $amineVehicle->setSeats(4);
        $manager->persist($amineVehicle);

        $salmaVehicle = new Vehicle();
        $salmaVehicle->setOwner($users['salma']);
        $salmaVehicle->setBrand('Renault');
        $salmaVehicle->setModel('Clio');
        $salmaVehicle->setPlate('67890-B-1');
        $salmaVehicle->setSeats(5);
        $manager->persist($salmaVehicle);
        $manager->flush();

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $coastalTrip = $this->tripCreation->create(
            driver: $users['amine'],
            vehicle: $amineVehicle,
            departureCity: $cities['Marrakech'],
            arrivalCity: $cities['Agadir'],
            intermediateCities: [$cities['Essaouira']],
            departureAt: $now->modify('+3 days')->setTime(8, 0),
            arrivalAt: $now->modify('+3 days')->setTime(15, 0),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(
                ['Marrakech', 'Essaouira', 'Agadir'],
                $cities
            ),
        );

        $royalTrip = $this->tripCreation->create(
            driver: $users['salma'],
            vehicle: $salmaVehicle,
            departureCity: $cities['Casablanca'],
            arrivalCity: $cities['Rabat'],
            intermediateCities: [],
            departureAt: $now->modify('+2 days')->setTime(9, 0),
            arrivalAt: $now->modify('+2 days')->setTime(11, 0),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Casablanca', 'Rabat'], $cities),
        );

        $this->bookingService->book(
            passenger: $users['sofia'],
            trip: $coastalTrip,
            fromPosition: 0,
            toPosition: 2,
            seats: 2
        );

        $this->bookingService->book(
            passenger: $users['yassine'],
            trip: $coastalTrip,
            fromPosition: 1,
            toPosition: 2,
            seats: 1
        );

        $this->bookingService->book(
            passenger: $users['yassine'],
            trip: $royalTrip,
            fromPosition: 0,
            toPosition: 1,
            seats: 1
        );
    }

    /**
     * @param list<string> $stopNames
     * @param array<string, City> $cities
     */
    private function suggestedPrice(array $stopNames, array $cities): string
    {
        $preview = $this->tripPreview->preview(
            array_map(static fn (string $name): City => $cities[$name], $stopNames),
            $this->setting()->getSuggestedPricePerKm()
        );

        return number_format($preview->suggestedPriceDirhams, 2, '.', '');
    }

    private function setting(): PlatformSetting
    {
        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting === null) {
            throw new \RuntimeException('Platform settings are missing');
        }

        return $setting;
    }

    private function hashPassword(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_BCRYPT);
    }
}
