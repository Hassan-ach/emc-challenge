<?php

declare(strict_types=1);

namespace App\Service\Booking;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Payment;
use App\Entity\PaymentStatus;
use App\Entity\Trip;
use App\Entity\TripStatus;
use App\Entity\User;
use App\Service\Money\Cents;
use Doctrine\ORM\EntityManagerInterface;

final class BookingService
{
    private const MAX_SEATS_PER_BOOKING = 4;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function book(
        User $passenger,
        Trip $trip,
        int $fromPosition,
        int $toPosition,
        int $seats,
        ?\DateTimeImmutable $now = null,
    ): Booking {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $passengerId = $passenger->getId();
        $tripId = $trip->getId();

        if ($seats < 1 || $seats > self::MAX_SEATS_PER_BOOKING) {
            throw new \InvalidArgumentException('A booking holds 1 to 4 seats');
        }
        if ($fromPosition >= $toPosition) {
            throw new \InvalidArgumentException('The boarding stop must come before the drop-off stop');
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $lockedId = $connection->fetchOne(
                'SELECT id FROM trip WHERE id = ? FOR UPDATE',
                [$tripId]
            );
            if ($lockedId === false) {
                throw new \DomainException('Trip not found');
            }

            $tripRow = $connection->fetchAssociative(
                'SELECT status, driver_id, seats_offered FROM trip WHERE id = ?',
                [$tripId]
            );
            if ($tripRow['status'] !== TripStatus::Published->value) {
                throw new \DomainException('This trip is not open for booking');
            }
            if ((int) $tripRow['driver_id'] === $passengerId) {
                throw new \DomainException('A driver cannot book their own trip');
            }

            $this->guardPositions($tripId, $fromPosition, $toPosition);

            $boardingAt = $connection->fetchOne(
                'SELECT scheduled_at FROM trip_stop WHERE trip_id = ? AND position = ?',
                [$tripId, $fromPosition]
            );
            $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            if ($nowUtc >= (string) $boardingAt) {
                throw new \DomainException('Booking closes at the boarding time of the departure stop');
            }

            $activeBookings = $connection->fetchAllAssociative(
                'SELECT passenger_id, from_position, to_position, seats
                 FROM booking
                 WHERE trip_id = ? AND status = ?
                   AND from_position < ? AND to_position > ?',
                [$tripId, BookingStatus::Confirmed->value, $toPosition, $fromPosition]
            );

            foreach ($activeBookings as $active) {
                if ((int) $active['passenger_id'] === $passengerId) {
                    throw new \DomainException('This passenger already has an overlapping booking on this trip');
                }
            }

            $seatsOffered = (int) $tripRow['seats_offered'];
            for ($segment = $fromPosition; $segment < $toPosition; ++$segment) {
                $occupied = 0;
                foreach ($activeBookings as $active) {
                    if ((int) $active['from_position'] <= $segment && (int) $active['to_position'] > $segment) {
                        $occupied += (int) $active['seats'];
                    }
                }
                if ($occupied + $seats > $seatsOffered) {
                    throw new \DomainException(sprintf(
                        'Not enough seats left on segment %d of this trip',
                        $segment
                    ));
                }
            }

            $priceCents = $this->portionPriceCents($tripId, $fromPosition, $toPosition);

            $booking = new Booking();
            $booking->setTrip($this->em->getReference(Trip::class, $tripId));
            $booking->setPassenger($this->em->getReference(User::class, $passengerId));
            $booking->setFromPosition($fromPosition);
            $booking->setToPosition($toPosition);
            $booking->setSeats($seats);
            $booking->setPrice(Cents::toDecimal($priceCents));

            $payment = new Payment();
            $payment->setBooking($booking);
            $payment->setAmount(Cents::toDecimal($priceCents * $seats));
            $payment->setStatus(PaymentStatus::Paid);
            $payment->setReference('SIM-'.bin2hex(random_bytes(16)));
            $payment->setPaidAt($now->setTimezone(new \DateTimeZone('UTC')));

            $this->em->persist($booking);
            $this->em->persist($payment);
            $this->em->flush();
            $connection->commit();

            return $booking;
        } catch (\Throwable $exception) {
            $connection->rollBack();
            if (isset($booking)) {
                $this->em->detach($booking);
            }
            if (isset($payment)) {
                $this->em->detach($payment);
            }

            throw $exception;
        }
    }

    private function guardPositions(int $tripId, int $fromPosition, int $toPosition): void
    {
        $maxPosition = (int) $this->em->getConnection()->fetchOne(
            'SELECT COALESCE(MAX(position), -1) FROM trip_stop WHERE trip_id = ?',
            [$tripId]
        );
        if ($fromPosition < 0 || $toPosition > $maxPosition) {
            throw new \InvalidArgumentException('Positions outside the stop chain of this trip');
        }
    }

    private function portionPriceCents(int $tripId, int $fromPosition, int $toPosition): int
    {
        $legPrices = $this->em->getConnection()->fetchFirstColumn(
            'SELECT leg_to_next_price FROM trip_stop
             WHERE trip_id = ? AND position >= ? AND position < ? ORDER BY position',
            [$tripId, $fromPosition, $toPosition]
        );
        if (count($legPrices) !== $toPosition - $fromPosition) {
            throw new \InvalidArgumentException('Positions outside the stop chain of this trip');
        }

        return array_sum(array_map(
            static fn (string $price): int => Cents::fromDecimal($price),
            $legPrices
        ));
    }

}
