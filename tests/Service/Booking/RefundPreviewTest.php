<?php

declare(strict_types=1);

namespace App\Tests\Service\Booking;

use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Booking\CancellationService;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripCreationService;
use App\Service\Trip\TripLifecycleService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RefundPreviewTest extends KernelTestCase
{
    public function testPreviewMatchesThePassengerTiers(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        if ($em->find(PlatformSetting::class, 1) === null) {
            $em->persist(PlatformSetting::defaults());
            $em->flush();
        }

        $driver = $this->user($em, 'drv.preview@example.com');
        $vehicle = new Vehicle();
        $vehicle->setOwner($driver)->setBrand('Dacia')->setModel('Logan')->setPlate('RF-111-AA')->setSeats(4);
        $em->persist($vehicle);
        $from = $this->city($em, 'Rabat-RF', 34.02, -6.84);
        $to = $this->city($em, 'Fès-RF', 34.03, -5.00);
        $em->flush();

        $creation = new TripCreationService(
            new TripPreviewService(new FakeOsrmClient(new RoutePlan(200_000, [200_000], null, false)), new InMemoryCache()),
            $em,
            new TripLifecycleService($em)
        );
        $trip = $creation->create(
            $driver,
            $vehicle,
            $from,
            $to,
            [],
            new \DateTimeImmutable('2026-12-10 08:00:00', new \DateTimeZone('UTC')),
            new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC')),
            3,
            '100.00'
        );
        $passenger = $this->user($em, 'psg.preview@example.com');
        $booking = (new BookingService($em))->book(
            $passenger,
            $trip,
            0,
            1,
            1,
            new \DateTimeImmutable('2026-12-01 08:00:00', new \DateTimeZone('UTC'))
        );
        $service = new CancellationService($em);

        $full = $service->previewPassengerRefund($booking, new \DateTimeImmutable('2026-12-08 08:00:00', new \DateTimeZone('UTC')));
        self::assertSame(100, $full->percent);
        $half = $service->previewPassengerRefund($booking, new \DateTimeImmutable('2026-12-09 12:00:00', new \DateTimeZone('UTC')));
        self::assertSame(50, $half->percent);
        $none = $service->previewPassengerRefund($booking, new \DateTimeImmutable('2026-12-10 07:00:00', new \DateTimeZone('UTC')));
        self::assertSame(0, $none->percent);
    }

    private function user(EntityManagerInterface $em, string $email): User
    {
        $user = new User();
        $user->setEmail($email)->setFirstName('A')->setLastName('B')->setPassword('x');
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function city(EntityManagerInterface $em, string $name, float $lat, float $lng): City
    {
        $city = new City();
        $city->setName($name)->setLatitude((string) $lat)->setLongitude((string) $lng);
        $em->persist($city);

        return $city;
    }
}
