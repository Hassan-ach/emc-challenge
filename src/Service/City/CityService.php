<?php

declare(strict_types=1);

namespace App\Service\City;

use App\Entity\City;
use Doctrine\ORM\EntityManagerInterface;

final class CityService
{
    private const MAX_NAME_LENGTH = 120;
    private const MAX_REGION_LENGTH = 120;
    private const MAX_LATITUDE = 90;
    private const MAX_LONGITUDE = 180;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function create(string $name, ?string $region, string $latitude, string $longitude): City
    {
        $name = $this->normalizeName($name);
        $region = $region === null ? null : $this->requireRegion($region);
        $latitude = $this->requireCoordinate($latitude, self::MAX_LATITUDE, 'latitude');
        $longitude = $this->requireCoordinate($longitude, self::MAX_LONGITUDE, 'longitude');

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $existing = $connection->fetchOne('SELECT id FROM city WHERE name = ? FOR UPDATE', [$name]);
            if ($existing !== false) {
                throw new \DomainException('A city already exists with this name');
            }

            $city = new City();
            $city->setName($name);
            $city->setRegion($region);
            $city->setLatitude($latitude);
            $city->setLongitude($longitude);

            $this->em->persist($city);
            $this->em->flush();
            $connection->commit();

            return $city;
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    private function normalizeName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '') {
            throw new \InvalidArgumentException('The city name is required');
        }
        if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
            throw new \InvalidArgumentException('The city name is too long');
        }

        return mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');
    }

    private function requireRegion(string $region): string
    {
        $region = trim(preg_replace('/\s+/u', ' ', $region) ?? '');
        if ($region === '') {
            throw new \InvalidArgumentException('The region must not be blank');
        }
        if (mb_strlen($region) > self::MAX_REGION_LENGTH) {
            throw new \InvalidArgumentException('The region is too long');
        }

        return mb_convert_case($region, MB_CASE_TITLE, 'UTF-8');
    }

    private function requireCoordinate(string $value, int $max, string $field): string
    {
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException(sprintf('The %s must be numeric', $field));
        }
        $normalized = (string) number_format((float) $value, 6, '.', '');
        if (abs((float) $normalized) > $max) {
            throw new \InvalidArgumentException(sprintf(
                'The %s must be between %d and %d',
                $field,
                -$max,
                $max
            ));
        }

        return $normalized;
    }
}
