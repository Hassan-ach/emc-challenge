<?php

declare(strict_types=1);

namespace App\Service\Trip;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Trip;
use App\Entity\User;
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
            ->where('b.trip = :trip')
            ->andWhere('b.status = :status')
            ->setParameter('trip', $trip->getId())
            ->setParameter('status', BookingStatus::Confirmed)
            ->orderBy('b.fromPosition', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
