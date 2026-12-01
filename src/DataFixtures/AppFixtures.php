<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Entity\Admin;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

class AppFixtures extends Fixture
{

    public function load(ObjectManager $manager): void
    {
        $this->loadCities($manager);
        $this->loadPlatformSetting($manager);
        $this->loadAccounts($manager);

        $manager->flush();
    }

    private function loadCities(ObjectManager $manager): void
    {
        $cities = [
            ['Casablanca', 'Casablanca-Settat', 33.573110, -7.589843],
            ['Rabat', 'Rabat-Salé-Kénitra', 34.020882, -6.841650],
            ['Marrakech', 'Marrakech-Safi', 31.629472, -7.981084],
            ['Agadir', 'Souss-Massa', 30.427755, -9.598107],
            ['Ouarzazate', 'Drâa-Tafilalet', 30.918934, -6.893414],
            ['Fès', 'Fès-Meknès', 34.033126, -5.000281],
            ['Tanger', 'Tanger-Tétouan-Al Hoceïma', 35.759465, -5.833990],
            ['Essaouira', 'Marrakech-Safi', 31.508492, -9.759535],
        ];

        foreach ($cities as [$name, $region, $latitude, $longitude]) {
            $city = new City();
            $city->setName($name);
            $city->setRegion($region);
            $city->setLatitude((string) $latitude);
            $city->setLongitude((string) $longitude);
            $manager->persist($city);
        }
    }

    private function loadPlatformSetting(ObjectManager $manager): void
    {
        $setting = new PlatformSetting();
        $setting->setId(1);
        $setting->setSuggestedPricePerKm('0.700');
        $setting->setMinPricePerKm('0.250');
        $setting->setMaxPricePerKm('1.200');
        $setting->setTimeMarginMinutes(15);
        $setting->setAutoCompleteAfterMinutes(120);
        $setting->setUpdatedAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $manager->persist($setting);
    }

    private function hashPassword(string $plainPassword): string
    {
        return password_hash($plainPassword, PASSWORD_BCRYPT);
    }

    private function loadAccounts(ObjectManager $manager): void
    {
        $admin = new Admin();
        $admin->setEmail('admin@covoiturage.local');
        $admin->setDisplayName('Opérateur plateforme');
        $admin->setPassword($this->hashPassword('adminpass'));
        $manager->persist($admin);

        $demoUsers = [
            ['amine@example.com', 'Amine', 'Benali', '+212600000001'],
            ['sofia@example.com', 'Sofia', 'El Idrissi', '+212600000002'],
            ['yassine@example.com', 'Yassine', 'Tazi', '+212600000003'],
            ['salma@example.com', 'Salma', 'Ouazzani', '+212600000004'],
        ];

        foreach ($demoUsers as [$email, $firstName, $lastName, $phone]) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName($firstName);
            $user->setLastName($lastName);
            $user->setPhone($phone);
            $user->setPassword($this->hashPassword('userpass'));
            $manager->persist($user);
        }
    }
}
