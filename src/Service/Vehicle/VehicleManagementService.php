<?php

declare(strict_types=1);

namespace App\Service\Vehicle;

use App\Entity\User;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;

final class VehicleManagementService
{
    private const MAX_BRAND_LENGTH = 60;
    private const MAX_MODEL_LENGTH = 60;
    private const MAX_PLATE_LENGTH = 20;
    private const MIN_SEATS = 2;
    private const MAX_SEATS = 9;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function register(
        User $owner,
        string $brand,
        string $model,
        string $plate,
        int $seats,
    ): Vehicle {
        $brand = $this->requireText($brand, 'brand', self::MAX_BRAND_LENGTH);
        $model = $this->requireText($model, 'model', self::MAX_MODEL_LENGTH);
        $plate = $this->normalizePlate($plate);
        $this->guardSeats($seats);

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $this->assertPlateAvailable($connection, $plate);

            $vehicle = new Vehicle();
            $vehicle->setOwner($owner);
            $vehicle->setBrand($brand);
            $vehicle->setModel($model);
            $vehicle->setPlate($plate);
            $vehicle->setSeats($seats);

            $this->em->persist($vehicle);
            $this->em->flush();
            $connection->commit();

            return $vehicle;
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    public function update(
        Vehicle $vehicle,
        User $actor,
        string $brand,
        string $model,
        string $plate,
        int $seats,
    ): Vehicle {
        if ($vehicle->getOwner()?->getId() !== $actor->getId()) {
            throw new \DomainException('Only the vehicle owner can update it');
        }

        $brand = $this->requireText($brand, 'brand', self::MAX_BRAND_LENGTH);
        $model = $this->requireText($model, 'model', self::MAX_MODEL_LENGTH);
        $plate = $this->normalizePlate($plate);
        $this->guardSeats($seats);

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $connection->fetchOne('SELECT id FROM vehicle WHERE id = ? FOR UPDATE', [$vehicle->getId()]);

            $existingId = $connection->fetchOne(
                'SELECT id FROM vehicle WHERE plate = ? FOR UPDATE',
                [$plate]
            );
            if ($existingId !== false && (int) $existingId !== $vehicle->getId()) {
                throw new \DomainException('A vehicle already exists with this plate');
            }

            $vehicle->setBrand($brand);
            $vehicle->setModel($model);
            $vehicle->setPlate($plate);
            $vehicle->setSeats($seats);

            $this->em->flush();
            $connection->commit();

            return $vehicle;
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    private function assertPlateAvailable(\Doctrine\DBAL\Connection $connection, string $plate): void
    {
        $existing = $connection->fetchOne('SELECT id FROM vehicle WHERE plate = ? FOR UPDATE', [$plate]);
        if ($existing !== false) {
            throw new \DomainException('A vehicle already exists with this plate');
        }
    }

    private function requireText(string $value, string $field, int $maxLength): string
    {
        $value = trim($value);
        if ($value === '') {
            throw new \InvalidArgumentException(sprintf('The %s is required', $field));
        }
        if (mb_strlen($value) > $maxLength) {
            throw new \InvalidArgumentException(sprintf('The %s is too long', $field));
        }

        return $value;
    }

    private function normalizePlate(string $plate): string
    {
        $plate = strtoupper(trim($plate));
        if ($plate === '') {
            throw new \InvalidArgumentException('The plate is required');
        }
        if (mb_strlen($plate) > self::MAX_PLATE_LENGTH) {
            throw new \InvalidArgumentException('The plate is too long');
        }

        return $plate;
    }

    private function guardSeats(int $seats): void
    {
        if ($seats < self::MIN_SEATS || $seats > self::MAX_SEATS) {
            throw new \InvalidArgumentException(sprintf(
                'The vehicle must hold between %d and %d seats',
                self::MIN_SEATS,
                self::MAX_SEATS
            ));
        }
    }
}
