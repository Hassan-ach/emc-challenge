<?php

declare(strict_types=1);

namespace App\Service\Booking;

use App\Entity\Booking;
use App\Service\Money\Cents;

final class BookingAmounts
{
    public static function unitPrice(Booking $booking): ?string
    {
        return $booking->getPrice();
    }

    public static function totalPaid(Booking $booking): ?string
    {
        $payment = $booking->getPayment();
        if ($payment !== null && $payment->getAmount() !== null) {
            return $payment->getAmount();
        }

        $unit = $booking->getPrice();
        $seats = (int) $booking->getSeats();
        if ($unit === null || $seats < 1) {
            return null;
        }

        return Cents::toDecimal(Cents::fromDecimal($unit) * $seats);
    }
}