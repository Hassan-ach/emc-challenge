<?php

declare(strict_types=1);

namespace App\Service\Booking;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\CancelledBy;
use App\Entity\Payment;
use App\Entity\PaymentStatus;
use App\Entity\Trip;
use App\Entity\TripStatus;
use App\Service\Routing\Cents;
use Doctrine\ORM\EntityManagerInterface;

final class CancellationService
{
    private const int FULL_REFUND_HOURS = 24;

    private const int HALF_REFUND_HOURS = 2;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function cancelByPassenger(Booking $booking, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($booking->getStatus() !== BookingStatus::Confirmed) {
            throw new \DomainException('This booking is already cancelled');
        }

        $boardingAt = $this->boardingAt($booking);
        $hoursBeforeBoarding = ($boardingAt->getTimestamp() - $now->getTimestamp()) / 3600;

        $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
        if ($payment === null) {
            throw new \RuntimeException('The booking has no payment to refund');
        }

        $amountCents = Cents::fromDecimal($payment->getAmount());
        if ($hoursBeforeBoarding > self::FULL_REFUND_HOURS) {
            $refundCents = $amountCents;
        } elseif ($hoursBeforeBoarding > self::HALF_REFUND_HOURS) {
            $refundCents = (int) round($amountCents / 2);
        } else {
            $refundCents = 0;
        }

        $this->applyCancellation($booking, CancelledBy::Passenger, $now);
        $this->applyRefund($payment, $refundCents, $now);

        $this->em->flush();
    }

    public function cancelTrip(Trip $trip, CancelledBy $actor, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        if ($trip->getStatus() === TripStatus::Cancelled) {
            throw new \DomainException('This trip is already cancelled');
        }

        $trip->setStatus(TripStatus::Cancelled);

        $bookings = $this->em->getRepository(Booking::class)->findBy([
            'trip' => $trip,
            'status' => BookingStatus::Confirmed,
        ]);
        foreach ($bookings as $booking) {
            $this->applyCancellation($booking, $actor, $now);
            $payment = $this->em->getRepository(Payment::class)->findOneBy(['booking' => $booking]);
            if ($payment !== null) {
                $this->applyRefund($payment, Cents::fromDecimal($payment->getAmount()), $now);
            }
        }

        $this->em->flush();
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
