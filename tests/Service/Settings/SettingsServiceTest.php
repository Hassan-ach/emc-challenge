<?php

declare(strict_types=1);

namespace App\Tests\Service\Settings;

use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Settings\SettingsService;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Trip\TripCreationService;
use App\Service\Trip\TripLifecycleService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class SettingsServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private SettingsService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->service = new SettingsService($this->em);
        $this->seedSettings();
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testUpdateChangesEverySettingAndStampsTheTimestamp(): void
    {
        $before = $this->em->find(PlatformSetting::class, 1);

        $this->service->update(
            suggestedPricePerKm: '0.35',
            minPricePerKm: '0.15',
            maxPricePerKm: '1.20',
            timeMarginMinutes: 20,
            autoCompleteAfterMinutes: 90,
            now: new \DateTimeImmutable('2026-12-02 12:00:00', new \DateTimeZone('UTC'))
        );

        $this->em->clear();
        $persisted = $this->em->find(PlatformSetting::class, 1);
        self::assertNotNull($persisted);
        self::assertSame($before->getId(), $persisted->getId());
        self::assertSame('0.350', $persisted->getSuggestedPricePerKm());
        self::assertSame('0.150', $persisted->getMinPricePerKm());
        self::assertSame('1.200', $persisted->getMaxPricePerKm());
        self::assertSame(20, $persisted->getTimeMarginMinutes());
        self::assertSame(90, $persisted->getAutoCompleteAfterMinutes());
        self::assertSame('2026-12-02 12:00:00', $persisted->getUpdatedAt()->format('Y-m-d H:i:s'));
    }

    public function testUpdateRefusesAMinimumEqualOrAboveTheMaximum(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The minimum price per km cannot reach the maximum');
        $this->service->update('0.35', '1.20', '1.20', 20, 90);
    }

    public function testUpdateRefusesANonPositiveSuggestedPrice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The suggested price per km must be positive');
        $this->service->update('0.00', '0.15', '1.20', 20, 90);
    }

    public function testUpdateRefusesAZeroMinimum(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->update('0.35', '0', '1.20', 20, 90);
    }

    public function testUpdateRefusesANonNumericPrice(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->update('cheap', '0.15', '1.20', 20, 90);
    }

    public function testUpdateRefusesANegativeTimeMargin(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The display margin must be at least 0 minutes');
        $this->service->update('0.35', '0.15', '1.20', -1, 90);
    }

    public function testUpdateRefusesANegativeGracePeriod(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The automatic completion delay must be at least 0 minutes');
        $this->service->update('0.35', '0.15', '1.20', 20, -1);
    }

    public function testUpdateRefusesAPriceAboveTheColumnCapacity(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->update('0.35', '0.15', '1000.000', 20, 90);
    }

    public function testUpdateNeverTouchesExistingTrips(): void
    {
        $trip = $this->createTrip();

        $this->service->update('0.990', '0.900', '0.950', 30, 200);

        $this->em->clear();
        $untouched = $this->em->find(Trip::class, $trip->getId());
        self::assertNotNull($untouched);
        self::assertSame('120.00', $untouched->getPricePerSeat());
        self::assertSame('0.600', $untouched->getPricePerKm());
    }

    private function createTrip(): Trip
    {
        $driver = new User();
        $driver->setEmail('settings-trip-driver@example.com');
        $driver->setFirstName('Trip');
        $driver->setLastName('Fixture');
        $driver->setPassword('irrelevant');
        $vehicle = new Vehicle();
        $vehicle->setOwner($driver);
        $vehicle->setBrand('Dacia');
        $vehicle->setModel('Logan');
        $vehicle->setPlate('SS-111-SS');
        $vehicle->setSeats(4);
        $cityA = new City();
        $cityA->setName('Settingsville');
        $cityA->setLatitude('31.600000');
        $cityA->setLongitude('-8.000000');
        $cityB = new City();
        $cityB->setName('Settingsport');
        $cityB->setLatitude('30.400000');
        $cityB->setLongitude('-9.600000');
        $this->em->persist($driver);
        $this->em->persist($vehicle);
        $this->em->persist($cityA);
        $this->em->persist($cityB);
        $this->em->flush();

        $creation = new TripCreationService(
            new TripPreviewService(
                new FakeOsrmClient(new RoutePlan(200_000, [200_000], null, false)),
                new InMemoryCache()
            ),
            $this->em,
            new TripLifecycleService($this->em)
        );

        return $creation->create(
            driver: $driver,
            vehicle: $vehicle,
            departureCity: $cityA,
            arrivalCity: $cityB,
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-10 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-10 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '120.00'
        );
    }

    private function seedSettings(): void
    {
        if ($this->em->find(PlatformSetting::class, 1) === null) {
            $this->em->persist(PlatformSetting::defaults());
            $this->em->flush();
        }
    }
}
