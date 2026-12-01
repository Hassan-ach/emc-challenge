<?php

declare(strict_types=1);

namespace App\Service\Booking;

use App\Entity\Admin;
use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\CancelledBy;
use App\Entity\Payment;
use App\Entity\PaymentStatus;
use App\Entity\Trip;
use App\Entity\TripStatus;
use App\Entity\User;
use App\Service\Routing\Cents;
use Doctrine\ORM\EntityManagerInterface;

final class CancellationService
{
    private const FULL_REFUND_HOURS = 24;

    private const HALF_REFUND_HOURS = 2;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function cancelByPassenger(Booking $booking, User $passenger, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->assertPassengerOwnsBooking($booking, $passenger);

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $tripId = (int) $booking->getTrip()->getId();
            $this->lockTripRow($connection, $tripId);

            $status = $connection->fetchOne(
                'SELECT status FROM booking WHERE id = ?',
                [$booking->getId()]
            );
            if ($status !== BookingStatus::Confirmed->value) {
                throw new \DomainException('This booking is already cancelled');
            }

            $this->applyCancellation($booking, CancelledBy::Passenger, $now);
            $this->refundTiered($booking, $now);

            $this->em->flush();
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    public function cancelTrip(Trip $trip, User|Admin $actor, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $cancelledBy = $this->resolveActor($trip, $actor);

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $tripId = (int) $trip->getId();
            $this->lockTripRow($connection, $tripId);

            $status = $connection->fetchOne(
                'SELECT status FROM trip WHERE id = ?',
                [$tripId]
            );
            if ($status === TripStatus::Cancelled->value) {
                throw new \DomainException('This trip is already cancelled');
            }
            if ($trip->getCompletedAt() !== null) {
                throw new \DomainException('A completed trip cannot be cancelled');
            }
            $trip->setStatus(TripStatus::Cancelled);

            $confirmedIds = $connection->fetchFirstColumn(
                'SELECT id FROM booking WHERE trip_id = ? AND status = ?',
                [$tripId, BookingStatus::Confirmed->value]
            );
            foreach ($confirmedIds as $bookingId) {
                $booking = $this->em->find(Booking::class, (int) $bookingId);
                if ($booking === null) {
                    continue;
                }
                $this->applyCancellation($booking, $cancelledBy, $now);
                $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
                if ($payment !== null) {
                    $this->applyRefund($payment, Cents::fromDecimal($payment->getAmount()), $now);
                }
            }

            $this->em->flush();
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    private function assertPassengerOwnsBooking(Booking $booking, User $passenger): void
    {
        if ($booking->getPassenger()?->getId() !== $passenger->getId()) {
            throw new \DomainException('Only the passenger of this booking can cancel it');
        }
    }

    private function resolveActor(Trip $trip, User|Admin $actor): CancelledBy
    {
        if ($actor instanceof Admin) {
            return CancelledBy::Admin;
        }
        if ($trip->getDriver()?->getId() === $actor->getId()) {
            return CancelledBy::Driver;
        }

        throw new \DomainException('Only the trip owner or an administrator can cancel a trip');
    }

    private function lockTripRow($connection, int $tripId): void
    {
        $lockedId = $connection->fetchOne(
            'SELECT id FROM trip WHERE id = ? FOR UPDATE',
            [$tripId]
        );
        if ($lockedId === false) {
            throw new \DomainException('Trip not found');
        }
    }

    private function refundTiered(Booking $booking, \DateTimeImmutable $now): void
    {
        $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
        if ($payment === null) {
            throw new \RuntimeException('The booking has no payment to refund');
        }

        $boardingAt = $this->boardingAt($booking);
        $hoursBeforeBoarding = ($boardingAt->getTimestamp() - $now->getTimestamp()) / 3600;
        $amountCents = Cents::fromDecimal($payment->getAmount());

        if ($hoursBeforeBoarding > self::FULL_REFUND_HOURS) {
            $refundCents = $amountCents;
        } elseif ($hoursBeforeBoarding > self::HALF_REFUND_HOURS) {
            $refundCents = (int) round($amountCents / 2);
        } else {
            $refundCents = 0;
        }

        $this->applyRefund($payment, $refundCents, $now);
    }

    private function applyCancellation(Booking $booking, CancelledBy $actor, \DateTimeImmutable $now): void
    {
        $booking->setStatus(BookingStatus::Cancelled);
        $booking->setCancelledBy($actor);
        $booking->setCancelledAt($now);
    }

    private function applyRefund(Payment $payment, int $refundCents, \DateTimeImmutable $now): void
    {
        $payment->setRefundAmount(self::centsToDecimal($refundCents));
        if ($refundCents > 0) {
            $payment->setStatus(PaymentStatus::Refunded);
            $payment->setRefundedAt($now);
        }
    }

    private function boardingAt(Booking $booking): \DateTimeImmutable
    {
        $boardingAt = $this->em->getConnection()->fetchOne(
            'SELECT scheduled_at FROM trip_stop WHERE trip_id = ? AND position = ?',
            [$booking->getTrip()->getId(), $booking->getFromPosition()]
        );
        if ($boardingAt === false) {
            throw new \RuntimeException('The boarding stop of this booking no longer exists');
        }

        return new \DateTimeImmutable((string) $boardingAt, new \DateTimeZone('UTC'));
    }

    private static function centsToDecimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}
