<?php

declare(strict_types=1);

namespace App\Tests\Service\Vehicle;

use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Vehicle\VehicleManagementService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class VehicleManagementServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private VehicleManagementService $service;
    private User $owner;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->service = new VehicleManagementService($this->em);
        $this->owner = $this->user('vehicle-owner@example.com');
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testRegisterPersistsAVehicleWithANormalizedPlate(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', ' ab-123-cd ', 5);

        self::assertSame('AB-123-CD', $vehicle->getPlate());
        self::assertSame($this->owner->getId(), $vehicle->getOwner()?->getId());
        self::assertSame('Dacia', $vehicle->getBrand());
        self::assertSame('Logan', $vehicle->getModel());
        self::assertSame(5, $vehicle->getSeats());
    }

    public function testRegisterRefusesADuplicatePlate(): void
    {
        $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('A vehicle already exists with this plate');
        $this->service->register($this->owner, 'Renault', 'Clio', 'aa-111-aa', 4);
    }

    public function testRegisterRefusesAnOverlongPlate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The plate is too long');
        $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA-XYZ-1234567', 5);
    }

    public function testRegisterRefusesABlankBrand(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->register($this->owner, '   ', 'Logan', 'AA-111-AA', 5);
    }

    public function testRegisterRefusesAnOverlongBrand(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service->register($this->owner, str_repeat('a', 61), 'Logan', 'AA-111-AA', 5);
    }

    public function testRegisterRefusesAVehicleWithoutAPassengerSeat(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The vehicle must hold between 2 and 9 seats');
        $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 1);
    }

    public function testRegisterAcceptsNineSeats(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 9);

        self::assertSame(9, $vehicle->getSeats());
    }

    public function testRegisterRefusesTenSeats(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The vehicle must hold between 2 and 9 seats');
        $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 10);
    }

    public function testUpdateRefusesAPlateHeldByAnotherVehicle(): void
    {
        $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);
        $vehicleB = $this->service->register($this->owner, 'Renault', 'Clio', 'BB-222-BB', 4);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('A vehicle already exists with this plate');
        $this->service->update($vehicleB, $this->owner, 'Renault', 'Clio', 'AA-111-AA', 4);
    }

    public function testUpdateRefusesInvalidSeats(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The vehicle must hold between 2 and 9 seats');
        $this->service->update($vehicle, $this->owner, 'Dacia', 'Logan', 'AA-111-AA', 10);
    }

    public function testUpdateRefusesAnOverlongPlate(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        $this->expectException(\InvalidArgumentException::class);
        $this->service->update($vehicle, $this->owner, 'Dacia', 'Logan', 'AA-111-AA-XYZ-1234567', 5);
    }

    public function testUpdateRefusesABlankBrand(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        $this->expectException(\InvalidArgumentException::class);
        $this->service->update($vehicle, $this->owner, '   ', 'Logan', 'AA-111-AA', 5);
    }

    public function testTheUpdateTransactionLocksTheVehicleRowFirst(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);
        $collector = self::getContainer()->get('App\Testing\SqlCollectorMiddleware.default');
        $collector->reset();

        $this->service->update($vehicle, $this->owner, 'Dacia', 'Sandero', 'AA-111-AA', 5);

        self::assertStringContainsString('FROM vehicle', $collector->statements[0]);
        self::assertStringContainsString('WHERE id = ?', $collector->statements[0]);
        self::assertStringContainsString('FOR UPDATE', $collector->statements[0]);
    }

    public function testUpdateChangesTheFieldsForTheOwner(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        $updated = $this->service->update($vehicle, $this->owner, 'Renault', 'Kangoo', 'BB-222-BB', 7);

        self::assertSame('Renault', $updated->getBrand());
        self::assertSame('Kangoo', $updated->getModel());
        self::assertSame('BB-222-BB', $updated->getPlate());
        self::assertSame(7, $updated->getSeats());
    }

    public function testUpdateKeepsThePlateWhenOnlyTheModelChanges(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        $updated = $this->service->update($vehicle, $this->owner, 'Dacia', 'Sandero', 'AA-111-AA', 5);

        self::assertSame('AA-111-AA', $updated->getPlate());
        self::assertSame('Sandero', $updated->getModel());
    }

    public function testUpdateRefusesANonOwner(): void
    {
        $vehicle = $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only the vehicle owner can update it');
        $this->service->update($vehicle, $this->user('not-owner@example.com'), 'Dacia', 'Logan', 'AA-111-AA', 5);
    }

    public function testTheFirstStatementInsideTheTransactionIsThePlateLock(): void
    {
        $collector = self::getContainer()->get('App\Testing\SqlCollectorMiddleware.default');
        $collector->reset();

        $this->service->register($this->owner, 'Dacia', 'Logan', 'AA-111-AA', 5);

        self::assertStringContainsString('FOR UPDATE', $collector->statements[0]);
        self::assertStringContainsString('FROM vehicle', $collector->statements[0]);
    }

    private function user(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Vehicle');
            $user->setLastName('Owner');
            $user->setPassword('irrelevant');
            $this->em->persist($user);
            $this->em->flush();
        }

        return $user;
    }
}
