<?php

declare(strict_types=1);

namespace App\Service\Trip;

use App\Entity\Booking;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\TripStatus;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Money\Cents;
use App\Service\Routing\TripPreview;
use App\Service\Routing\TripPreviewService;
use Doctrine\ORM\EntityManagerInterface;

final class TripCreationService
{
    private const MAX_INTERMEDIATE_STOPS = 3;

    public function __construct(
        private readonly TripPreviewService $previewService,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function create(
        User $driver,
        Vehicle $vehicle,
        City $departureCity,
        City $arrivalCity,
        array $intermediateCities,
        \DateTimeImmutable $departureAt,
        \DateTimeImmutable $arrivalAt,
        int $seatsOffered,
        string $pricePerSeat,
    ): Trip {
        $this->guardChain($departureCity, $arrivalCity, $intermediateCities);
        $this->guardVehicle($driver, $vehicle, $seatsOffered);
        $this->guardTimes($departureAt, $arrivalAt);

        $stops = [$departureCity, ...$intermediateCities, $arrivalCity];
        $preview = $this->previewService->preview(
            $stops,
            $this->setting()->getSuggestedPricePerKm()
        );

        if ($preview->totalKmMeters <= 0) {
            throw new \DomainException('The route returned an empty distance');
        }

        $totalCents = Cents::fromDecimal($pricePerSeat);
        $pricePerKmCents = (int) round($totalCents * 1000 / $preview->totalKmMeters);
        $this->guardPriceCorridor($pricePerKmCents, $totalCents, $preview->totalKmMeters);

        $legPrices = PriceDistribution::distribute($totalCents, $preview->legKmMeters);

        $trip = new Trip();
        $trip->setDriver($driver);
        $trip->setVehicle($vehicle);
        $trip->setDepartureCity($departureCity);
        $trip->setArrivalCity($arrivalCity);
        $trip->setDepartureAt($departureAt);
        $trip->setArrivalAt($arrivalAt);
        $trip->setTotalKm(self::metersToKm($preview->totalKmMeters));
        $trip->setPricePerSeat(Cents::toDecimal($totalCents));
        $trip->setPricePerKm(Cents::toPerKmDecimal($pricePerKmCents));
        $trip->setSeatsOffered($seatsOffered);
        $trip->setRouteGeometry($preview->geometry);
        $trip->setDistanceEstimated($preview->estimated);

        $this->attachStops($trip, $stops, $preview, $legPrices, $departureAt, $arrivalAt);

        $this->em->persist($trip);
        $this->em->flush();

        return $trip;
    }

    public function edit(
        Trip $trip,
        User $actor,
        Vehicle $vehicle,
        City $departureCity,
        City $arrivalCity,
        array $intermediateCities,
        \DateTimeImmutable $departureAt,
        \DateTimeImmutable $arrivalAt,
        int $seatsOffered,
        string $pricePerSeat,
    ): Trip {
        if ($trip->getDriver()?->getId() !== $actor->getId()) {
            throw new \DomainException('Only the trip owner can edit it');
        }
        if ($trip->getStatus() !== TripStatus::Published) {
            throw new \DomainException('A cancelled trip is republished, not edited');
        }
        if ($this->em->getRepository(Booking::class)->count(['trip' => $trip]) > 0) {
            throw new \DomainException('A trip with at least one reservation is immutable');
        }

        $this->guardChain($departureCity, $arrivalCity, $intermediateCities);
        $this->guardVehicle($actor, $vehicle, $seatsOffered);
        $this->guardTimes($departureAt, $arrivalAt);

        $stops = [$departureCity, ...$intermediateCities, $arrivalCity];
        $preview = $this->previewService->preview($stops, $this->setting()->getSuggestedPricePerKm());
        if ($preview->totalKmMeters <= 0) {
            throw new \DomainException('The route returned an empty distance');
        }

        $totalCents = Cents::fromDecimal($pricePerSeat);
        $pricePerKmCents = (int) round($totalCents * 1000 / $preview->totalKmMeters);
        $this->guardPriceCorridor($pricePerKmCents, $totalCents, $preview->totalKmMeters);
        $legPrices = PriceDistribution::distribute($totalCents, $preview->legKmMeters);

        $trip->setVehicle($vehicle);
        $trip->setDepartureCity($departureCity);
        $trip->setArrivalCity($arrivalCity);
        $trip->setDepartureAt($departureAt);
        $trip->setArrivalAt($arrivalAt);
        $trip->setTotalKm(self::metersToKm($preview->totalKmMeters));
        $trip->setPricePerSeat(Cents::toDecimal($totalCents));
        $trip->setPricePerKm(Cents::toPerKmDecimal($pricePerKmCents));
        $trip->setSeatsOffered($seatsOffered);
        $trip->setRouteGeometry($preview->geometry);
        $trip->setDistanceEstimated($preview->estimated);

        $trip->getStops()->clear();
        $this->em->flush();
        $this->attachStops($trip, $stops, $preview, $legPrices, $departureAt, $arrivalAt);

        $this->em->flush();

        return $trip;
    }

    /**
     * @param list<City> $intermediateCities
     */
    private function guardChain(City $departureCity, City $arrivalCity, array $intermediateCities): void
    {
        if (count($intermediateCities) > self::MAX_INTERMEDIATE_STOPS) {
            throw new \InvalidArgumentException('A trip has at most 3 intermediate stops');
        }
        $all = [$departureCity, ...$intermediateCities, $arrivalCity];
        $ids = array_map(static fn (City $city): ?int => $city->getId(), $all);
        if (count($ids) !== count(array_unique($ids))) {
            throw new \InvalidArgumentException('A stop chain must not repeat a city');
        }
    }

    private function guardVehicle(User $driver, Vehicle $vehicle, int $seatsOffered): void
    {
        if ($vehicle->getOwner()?->getId() !== $driver->getId()) {
            throw new \InvalidArgumentException('The vehicle must belong to the driver');
        }
        if ($seatsOffered < 1 || $seatsOffered > $vehicle->getSeats() - 1) {
            throw new \InvalidArgumentException(sprintf(
                'Seats offered must be between 1 and %d for this vehicle',
                $vehicle->getSeats() - 1
            ));
        }
    }

    private function guardTimes(\DateTimeImmutable $departureAt, \DateTimeImmutable $arrivalAt): void
    {
        if ($arrivalAt <= $departureAt) {
            throw new \InvalidArgumentException('Arrival must be after departure');
        }
    }

    private function guardPriceCorridor(int $pricePerKmCents, int $totalCents, int $totalKmMeters): void
    {
        $setting = $this->setting();
        $min = Cents::fromDecimal($setting->getMinPricePerKm());
        $max = Cents::fromDecimal($setting->getMaxPricePerKm());

        if ($pricePerKmCents < $min || $pricePerKmCents > $max) {
            $km = $totalKmMeters / 1000;
            throw new \DomainException(sprintf(
                'Price outside the allowed corridor: for %.0f km, the total price must be between %s and %s MAD',
                $km,
                self::corridorTotal($min, $totalKmMeters),
                self::corridorTotal($max, $totalKmMeters)
            ));
        }
    }

    private function setting(): PlatformSetting
    {
        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting === null) {
            throw new \RuntimeException('Platform settings are missing');
        }

        return $setting;
    }

    /**
     * @param list<City> $cities
     * @param list<int> $legPrices
     */
    private function attachStops(
        Trip $trip,
        array $cities,
        TripPreview $preview,
        array $legPrices,
        \DateTimeImmutable $departureAt,
        \DateTimeImmutable $arrivalAt,
    ): void {
        $totalSeconds = $arrivalAt->getTimestamp() - $departureAt->getTimestamp();
        $cumulativeMeters = 0;
        $stopCount = count($cities);

        foreach ($cities as $position => $city) {
            if ($position > 0) {
                $cumulativeMeters += $preview->legKmMeters[$position - 1];
            }

            $stop = new TripStop();
            $stop->setTrip($trip);
            $stop->setPosition($position);
            $stop->setCity($city);

            if ($position === $stopCount - 1) {
                $stop->setScheduledAt($arrivalAt);
            } else {
                $stop->setScheduledAt($departureAt->modify(sprintf(
                    '+%d seconds',
                    (int) round($totalSeconds * $cumulativeMeters / $preview->totalKmMeters)
                )));
                $stop->setLegToNextKm(self::metersToKm($preview->legKmMeters[$position]));
                $stop->setLegToNextPrice(Cents::toDecimal($legPrices[$position]));
            }

            $trip->addStop($stop);
        }
    }

    private static function metersToKm(int $meters): string
    {
        return number_format($meters / 1000, 2, '.', '');
    }



    private static function corridorTotal(int $perKmCents, int $totalKmMeters): string
    {
        return Cents::toDecimal((int) round($perKmCents * $totalKmMeters / 1000));
    }
}
