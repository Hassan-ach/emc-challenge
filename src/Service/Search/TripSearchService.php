<?php

declare(strict_types=1);

namespace App\Service\Search;

use App\Entity\City;
use App\Entity\Trip;
use App\Service\Trip\TripStopNames;
use App\Entity\TripStatus;
use Doctrine\ORM\EntityManagerInterface;

final class TripSearchService
{
    private const QUERY = <<<'SQL'
        WITH portions AS (
          SELECT s_from.trip_id, s_from.position AS from_pos, s_to.position AS to_pos
          FROM trip_stop s_from
          JOIN trip_stop s_to ON s_to.trip_id = s_from.trip_id
          WHERE s_from.city_id = :from
            AND s_to.city_id   = :to
            AND s_from.position < s_to.position
            AND s_from.scheduled_at >= :day_start
            AND s_from.scheduled_at <  :day_end
            AND s_from.scheduled_at >  :now
        ),
        occupation AS (
          SELECT p.trip_id, p.from_pos, p.to_pos,
                 COALESCE(SUM(b.seats), 0) AS used
          FROM portions p
          JOIN trip_stop leg ON leg.trip_id = p.trip_id
                            AND leg.position >= p.from_pos
                            AND leg.position <  p.to_pos
          LEFT JOIN booking b
                 ON b.trip_id = p.trip_id
                AND b.status = 'confirmed'
                AND b.from_position <= leg.position
                AND b.to_position   >  leg.position
          GROUP BY p.trip_id, p.from_pos, p.to_pos, leg.position
        )
        SELECT t.id, o.from_pos, o.to_pos,
               t.seats_offered - MAX(o.used) AS seats_available
        FROM occupation o
        JOIN trip t ON t.id = o.trip_id
        WHERE t.status = :status
        GROUP BY t.id, o.from_pos, o.to_pos
        HAVING seats_available >= 1
        ORDER BY t.departure_at, t.id
        SQL;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return list<TripSearchResult>
     */
    public function search(City $from, City $to, \DateTimeImmutable $day, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'));
        $dayStart = $day->setTime(0, 0)->setTimezone(new \DateTimeZone('UTC'));
        $dayEnd = $dayStart->modify('+1 day');

        $rows = $this->em->getConnection()->fetchAllAssociative(self::QUERY, [
            'from' => $from->getId(),
            'to' => $to->getId(),
            'day_start' => $dayStart->format('Y-m-d H:i:s'),
            'day_end' => $dayEnd->format('Y-m-d H:i:s'),
            'now' => $nowUtc->format('Y-m-d H:i:s'),
            'status' => TripStatus::Published->value,
        ]);

        $tripsById = $this->loadTrips($rows);

        $results = [];
        foreach ($rows as $row) {
            $trip = $tripsById[(int) $row['id']] ?? null;
            if ($trip === null) {
                continue;
            }
            $fromPosition = (int) $row['from_pos'];
            $toPosition = (int) $row['to_pos'];
            $results[] = new TripSearchResult(
                trip: $trip,
                fromPosition: $fromPosition,
                toPosition: $toPosition,
                seatsAvailable: (int) $row['seats_available'],
                fromCity: TripStopNames::cityAt($trip, $fromPosition) ?? '',
                toCity: TripStopNames::cityAt($trip, $toPosition) ?? '',
            );
        }

        return $results;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return array<int, Trip>
     */
    private function loadTrips(array $rows): array
    {
        $ids = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['id'],
            $rows
        )));
        if ($ids === []) {
            return [];
        }

        $trips = $this->em->getRepository(Trip::class)->createQueryBuilder('t')
            ->leftJoin('t.driver', 'd')->addSelect('d')
            ->leftJoin('t.vehicle', 'v')->addSelect('v')
            ->leftJoin('t.stops', 's')->addSelect('s')
            ->leftJoin('s.city', 'sc')->addSelect('sc')
            ->leftJoin('t.departureCity', 'dc')->addSelect('dc')
            ->leftJoin('t.arrivalCity', 'ac')->addSelect('ac')
            ->where('t.id IN (:ids)')
            ->setParameter('ids', $ids)
            ->getQuery()
            ->getResult();

        $byId = [];
        foreach ($trips as $trip) {
            $byId[$trip->getId()] = $trip;
        }

        return $byId;
    }
}
