<?php

declare(strict_types=1);

namespace App\Service\Trip;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Trip;
use App\Entity\User;
use App\Service\Money\Cents;
use Doctrine\ORM\EntityManagerInterface;

final class TripReadService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return list<Trip>
     */
    public function tripsDrivenBy(User $driver): array
    {
        return $this->em->getRepository(Trip::class)->createQueryBuilder('t')
            ->leftJoin('t.vehicle', 'v')->addSelect('v')
            ->leftJoin('t.departureCity', 'dc')->addSelect('dc')
            ->leftJoin('t.arrivalCity', 'ac')->addSelect('ac')
            ->leftJoin('t.stops', 's')->addSelect('s')
            ->leftJoin('s.city', 'sc')->addSelect('sc')
            ->where('t.driver = :driver')
            ->setParameter('driver', $driver->getId())
            ->orderBy('t.departureAt', 'DESC')
            ->addOrderBy('t.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Booking>
     */
    public function bookingsOf(User $passenger): array
    {
        return $this->em->getRepository(Booking::class)->createQueryBuilder('b')
            ->join('b.trip', 't')->addSelect('t')
            ->leftJoin('t.driver', 'd')->addSelect('d')
            ->leftJoin('t.departureCity', 'dc')->addSelect('dc')
            ->leftJoin('t.arrivalCity', 'ac')->addSelect('ac')
            ->leftJoin('t.stops', 'ts')->addSelect('ts')
            ->leftJoin('ts.city', 'tsc')->addSelect('tsc')
            ->leftJoin('b.payment', 'bpay')->addSelect('bpay')
            ->where('b.passenger = :passenger')
            ->andWhere('b.status = :status')
            ->setParameter('passenger', $passenger->getId())
            ->setParameter('status', BookingStatus::Confirmed)
            ->orderBy('t.departureAt', 'DESC')
            ->addOrderBy('b.id', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Booking>
     */
    public function confirmedBookingsFor(Trip $trip): array
    {
        return $this->em->getRepository(Booking::class)->createQueryBuilder('b')
            ->join('b.passenger', 'p')->addSelect('p')
            ->join('b.trip', 't')->addSelect('t')
            ->leftJoin('t.stops', 'ts')->addSelect('ts')
            ->leftJoin('ts.city', 'tsc')->addSelect('tsc')
            ->leftJoin('b.payment', 'bpay')->addSelect('bpay')
            ->where('b.trip = :trip')
            ->andWhere('b.status = :status')
            ->setParameter('trip', $trip->getId())
            ->setParameter('status', BookingStatus::Confirmed)
            ->orderBy('b.fromPosition', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function hasConfirmedBookings(Trip $trip): bool
    {
        return $this->em->getRepository(Booking::class)->count([
            'trip' => $trip,
            'status' => BookingStatus::Confirmed,
        ]) > 0;
    }

    public function passengerHasOverlappingBooking(
        User $passenger,
        Trip $trip,
        int $fromPosition,
        int $toPosition,
    ): bool {
        $count = (int) $this->em->getRepository(Booking::class)->createQueryBuilder('b')
            ->select('COUNT(b.id)')
            ->where('b.trip = :trip')
            ->andWhere('b.passenger = :passenger')
            ->andWhere('b.status = :status')
            ->andWhere('b.fromPosition < :toPosition')
            ->andWhere('b.toPosition > :fromPosition')
            ->setParameter('trip', $trip->getId())
            ->setParameter('passenger', $passenger->getId())
            ->setParameter('status', BookingStatus::Confirmed)
            ->setParameter('toPosition', $toPosition)
            ->setParameter('fromPosition', $fromPosition)
            ->getQuery()
            ->getSingleScalarResult();

        return $count > 0;
    }

    public function seatsAvailable(Trip $trip, int $fromPosition, int $toPosition): int
    {
        $bookings = $this->confirmedBookingsFor($trip);
        $maxUsed = 0;
        for ($segment = $fromPosition; $segment < $toPosition; ++$segment) {
            $used = 0;
            foreach ($bookings as $booking) {
                if ($booking->getFromPosition() <= $segment && $booking->getToPosition() > $segment) {
                    $used += (int) $booking->getSeats();
                }
            }
            $maxUsed = max($maxUsed, $used);
        }

        return max(0, (int) $trip->getSeatsOffered() - $maxUsed);
    }

    public function portionPrice(Trip $trip, int $fromPosition, int $toPosition): string
    {
        return Cents::toDecimal($this->portionPriceCents($trip, $fromPosition, $toPosition));
    }

    /**
     * @return array{
     *     legCents: array<int, int>,
     *     stopCount: int,
     *     seatsOffered: int,
     *     segmentUsed: list<int>
     * }
     */
    public function bookingPanelData(Trip $trip): array
    {
        $legCents = [];
        $maxPosition = 0;
        foreach ($trip->getStops() as $stop) {
            $position = (int) $stop->getPosition();
            $maxPosition = max($maxPosition, $position);
            if ($stop->getLegToNextPrice() !== null) {
                $legCents[$position] = Cents::fromDecimal($stop->getLegToNextPrice());
            }
        }

        $stopCount = $maxPosition + 1;
        $segmentCount = max(0, $stopCount - 1);
        $segmentUsed = array_fill(0, $segmentCount, 0);
        foreach ($this->confirmedBookingsFor($trip) as $booking) {
            $from = (int) $booking->getFromPosition();
            $to = (int) $booking->getToPosition();
            $seats = (int) $booking->getSeats();
            for ($segment = $from; $segment < $to; ++$segment) {
                if ($segment < $segmentCount) {
                    $segmentUsed[$segment] += $seats;
                }
            }
        }

        return [
            'legCents' => $legCents,
            'stopCount' => $stopCount,
            'seatsOffered' => (int) $trip->getSeatsOffered(),
            'segmentUsed' => $segmentUsed,
        ];
    }

    private function portionPriceCents(Trip $trip, int $fromPosition, int $toPosition): int
    {
        if ($fromPosition >= $toPosition) {
            return 0;
        }

        $cents = 0;
        foreach ($trip->getStops() as $stop) {
            $position = (int) $stop->getPosition();
            if ($position >= $fromPosition && $position < $toPosition && $stop->getLegToNextPrice() !== null) {
                $cents += Cents::fromDecimal($stop->getLegToNextPrice());
            }
        }

        return $cents;
    }

    /**
     * @return list<int>
     */
    public function authoredReviewIds(User $author): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT booking_id FROM review WHERE author_id = ?',
            [$author->getId()]
        );

        return array_map(static fn (array $row): int => (int) $row['booking_id'], $rows);
    }
}
