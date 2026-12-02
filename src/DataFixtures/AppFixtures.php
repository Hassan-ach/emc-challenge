<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Admin;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Booking\CancellationService;
use App\Service\Review\ReviewService;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripCreationService;
use App\Service\Trip\TripLifecycleService;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(
        private readonly TripCreationService $tripCreation,
        private readonly BookingService $bookingService,
        private readonly CancellationService $cancellation,
        private readonly ReviewService $reviews,
        private readonly TripLifecycleService $lifecycle,
        private readonly TripPreviewService $tripPreview,
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        $cities = $this->loadCities($manager);
        $this->loadPlatformSetting($manager);
        $accounts = $this->loadAccounts($manager);
        $manager->flush();

        $this->loadDemoTrips($accounts, $cities, $manager);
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
     * @return array<string, User>
     */
    private function loadAccounts(ObjectManager $manager): array
    {
        $admin = new Admin();
        $admin->setEmail('admin@covoiturage.local');
        $admin->setDisplayName('Opérateur plateforme');
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'adminpass'));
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
            $user->setPassword($this->passwordHasher->hashPassword($user, 'userpass'));
            $manager->persist($user);
            $users[$key] = $user;
        }

        return $users;
    }

    /**
     * @param array<string, User> $users
     * @param array<string, City> $cities
     */
    private function loadDemoTrips(array $users, array $cities, ObjectManager $manager): void
    {
        $amineVehicle = $this->vehicle($manager, $users['amine'], 'Dacia', 'Logan', '12345-A-6', 4);
        $salmaVehicle = $this->vehicle($manager, $users['salma'], 'Renault', 'Clio', '67890-B-1', 5);
        $manager->flush();

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $coastalTrip = $this->tripCreation->create(
            driver: $users['amine'],
            vehicle: $amineVehicle,
            departureCity: $cities['Marrakech'],
            arrivalCity: $cities['Agadir'],
            intermediateCities: [$cities['Essaouira']],
            departureAt: $now->modify('+5 days')->setTime(8, 0),
            arrivalAt: $now->modify('+5 days')->setTime(15, 0),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Marrakech', 'Essaouira', 'Agadir'], $cities),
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

        $this->tripCreation->create(
            driver: $users['amine'],
            vehicle: $amineVehicle,
            departureCity: $cities['Fès'],
            arrivalCity: $cities['Tanger'],
            intermediateCities: [],
            departureAt: $now->modify('+7 days')->setTime(7, 30),
            arrivalAt: $now->modify('+7 days')->setTime(12, 0),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Fès', 'Tanger'], $cities),
        );

        $soonTrip = $this->tripCreation->create(
            driver: $users['salma'],
            vehicle: $salmaVehicle,
            departureCity: $cities['Rabat'],
            arrivalCity: $cities['Tanger'],
            intermediateCities: [],
            departureAt: $now->modify('+10 hours'),
            arrivalAt: $now->modify('+14 hours'),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Rabat', 'Tanger'], $cities),
        );

        $this->bookingService->book($users['sofia'], $coastalTrip, 0, 2, 1, $now);
        $this->bookingService->book($users['yassine'], $coastalTrip, 1, 2, 1, $now);
        $this->bookingService->book($users['yassine'], $royalTrip, 0, 1, 1, $now);
        $this->bookingService->book($users['sofia'], $soonTrip, 0, 1, 1, $now);

        $lastMinuteTrip = $this->tripCreation->create(
            driver: $users['amine'],
            vehicle: $amineVehicle,
            departureCity: $cities['Casablanca'],
            arrivalCity: $cities['Rabat'],
            intermediateCities: [],
            departureAt: $now->modify('+90 minutes'),
            arrivalAt: $now->modify('+3 hours'),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Casablanca', 'Rabat'], $cities),
        );
        $this->bookingService->book($users['yassine'], $lastMinuteTrip, 0, 1, 1, $now);

        $cancelledTrip = $this->tripCreation->create(
            driver: $users['salma'],
            vehicle: $salmaVehicle,
            departureCity: $cities['Casablanca'],
            arrivalCity: $cities['Marrakech'],
            intermediateCities: [],
            departureAt: $now->modify('+10 days')->setTime(6, 0),
            arrivalAt: $now->modify('+10 days')->setTime(10, 30),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Casablanca', 'Marrakech'], $cities),
        );
        $this->bookingService->book($users['yassine'], $cancelledTrip, 0, 1, 1, $now);
        $this->cancellation->cancelTrip($cancelledTrip, $users['salma'], $now);

        $pastDeparture = $now->modify('-4 days')->setTime(8, 0);
        $pastArrival = $now->modify('-4 days')->setTime(14, 0);
        $completedTrip = $this->tripCreation->create(
            driver: $users['amine'],
            vehicle: $amineVehicle,
            departureCity: $cities['Agadir'],
            arrivalCity: $cities['Marrakech'],
            intermediateCities: [$cities['Essaouira']],
            departureAt: $pastDeparture,
            arrivalAt: $pastArrival,
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Agadir', 'Essaouira', 'Marrakech'], $cities),
        );
        $completedBooking = $this->bookingService->book(
            $users['sofia'],
            $completedTrip,
            0,
            2,
            1,
            $pastDeparture->modify('-2 days')
        );
        $this->lifecycle->complete($completedTrip, $users['amine'], $pastArrival->modify('+30 minutes'));

        $ratedTrip = $this->tripCreation->create(
            driver: $users['salma'],
            vehicle: $salmaVehicle,
            departureCity: $cities['Rabat'],
            arrivalCity: $cities['Fès'],
            intermediateCities: [],
            departureAt: $now->modify('-8 days')->setTime(9, 0),
            arrivalAt: $now->modify('-8 days')->setTime(13, 0),
            seatsOffered: 3,
            pricePerSeat: $this->suggestedPrice(['Rabat', 'Fès'], $cities),
        );
        $ratedBooking = $this->bookingService->book(
            $users['yassine'],
            $ratedTrip,
            0,
            1,
            1,
            $now->modify('-10 days')
        );
        $this->lifecycle->complete($ratedTrip, $users['salma'], $now->modify('-8 days')->setTime(14, 0));
        $this->reviews->create($ratedBooking, $users['yassine'], 5, 'Trajet fluide, ponctuelle.', $now->modify('-7 days'));
        $this->reviews->create($ratedBooking, $users['salma'], 4, 'Passager agréable.', $now->modify('-7 days'));
    }

    private function vehicle(ObjectManager $manager, User $owner, string $brand, string $model, string $plate, int $seats): Vehicle
    {
        $vehicle = new Vehicle();
        $vehicle->setOwner($owner);
        $vehicle->setBrand($brand);
        $vehicle->setModel($model);
        $vehicle->setPlate($plate);
        $vehicle->setSeats($seats);
        $manager->persist($vehicle);

        return $vehicle;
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

        return number_format($preview->suggestedPriceMillimes / 1000, 2, '.', '');
    }

    private function setting(): PlatformSetting
    {
        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting === null) {
            throw new \RuntimeException('Platform settings are missing');
        }

        return $setting;
    }
}
