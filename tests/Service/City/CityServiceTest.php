<?php

declare(strict_types=1);

namespace App\Tests\Service\City;

use App\Entity\City;
use App\Service\City\CityService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CityServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private CityService $service;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->service = new CityService($this->em);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testCreatePersistsANormalizedCity(): void
    {
        $city = $this->service->create('  marrakech  ', 'marrakech-safi', '31.629472', '-7.981084');

        self::assertSame('Marrakech', $city->getName());
        self::assertSame('Marrakech-Safi', $city->getRegion());
        self::assertSame('31.629472', $city->getLatitude());
        self::assertSame('-7.981084', $city->getLongitude());
    }

    public function testCreateRefusesADuplicateNameRegardlessOfCase(): void
    {
        $this->service->create('Marrakech', null, '31.629472', '-7.981084');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('A city already exists with this name');
        $this->service->create('MARRAKECH', null, '31.629472', '-7.981084');
    }

    public function testCreateRefusesAnEmptyName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->create('   ', null, '31.629472', '-7.981084');
    }

    public function testCreateRefusesAnOverlongName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->create(str_repeat('a', 121), null, '31.629472', '-7.981084');
    }

    public function testCreateRefusesALatitudeOutOfRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('latitude');
        $this->service->create('Agadir', null, '90.5', '-9.598107');
    }

    public function testCreateRefusesALongitudeOutOfRange(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('longitude');
        $this->service->create('Agadir', null, '30.427755', '-180.1');
    }

    public function testCreateRefusesNonNumericCoordinates(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->create('Agadir', null, 'north', '-9.598107');
    }

    public function testCreateRefusesAnOverlongRegion(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->create('Agadir', str_repeat('a', 121), '30.427755', '-9.598107');
    }

    public function testCreateAcceptsTheCoordinateBoundaries(): void
    {
        $pole = $this->service->create('Pole', null, '90.000000', '180.000000');

        self::assertSame('90.000000', $pole->getLatitude());
        self::assertSame('180.000000', $pole->getLongitude());
    }

    public function testCreateStripsUnicodeWhitespaceFromTheName(): void
    {
        $city = $this->service->create("Marrakech\u{00A0}", null, '31.629472', '-7.981084');

        self::assertSame('Marrakech', $city->getName());
    }

    public function testCreateCollapsesInteriorWhitespaceInTheName(): void
    {
        $city = $this->service->create('sidi   ifni', null, '30.0', '-9.0');

        self::assertSame('Sidi Ifni', $city->getName());
    }

    public function testCreateRefusesABlankRegion(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->create('Agadir', '   ', '30.427755', '-9.598107');
    }

    public function testCreateRefusesNonNumericLongitude(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->create('Agadir', null, '30.427755', 'west');
    }

    public function testTheFirstStatementInsideTheTransactionIsTheNameLock(): void
    {
        $collector = self::getContainer()->get('App\Testing\SqlCollectorMiddleware.default');
        $collector->reset();

        $this->service->create('Marrakech', null, '31.629472', '-7.981084');

        self::assertStringContainsString('FOR UPDATE', $collector->statements[0]);
        self::assertStringContainsString('FROM city', $collector->statements[0]);
    }

    public function testUpdateRenamesACity(): void
    {
        $city = $this->service->create('Taroudant', null, '30.470000', '-8.880000');
        $this->service->update($city, 'Taroudannt', 'Souss-Massa', '30.470000', '-8.880000');

        self::assertSame('Taroudannt', $city->getName());
        self::assertSame('Souss-Massa', $city->getRegion());
    }

    public function testDeleteRemovesAnUnusedCity(): void
    {
        $city = $this->service->create('Tiznit', null, '29.700000', '-9.730000');
        $id = $city->getId();
        $this->service->delete($city);

        self::assertNull($this->em->find(City::class, $id));
    }
}
