<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Booking;

use App\Entity\Booking;
use App\Entity\Payment;
use App\Service\Booking\BookingAmounts;
use PHPUnit\Framework\TestCase;

final class BookingAmountsTest extends TestCase
{
    public function testTotalPaidUsesPaymentAmountWhenPresent(): void
    {
        $booking = new Booking();
        $booking->setPrice('120.00');
        $booking->setSeats(2);
        $payment = new Payment();
        $payment->setAmount('240.00');
        $payment->setBooking($booking);

        self::assertSame('120.00', BookingAmounts::unitPrice($booking));
        self::assertSame('240.00', BookingAmounts::totalPaid($booking));
    }

    public function testTotalPaidFallsBackToUnitTimesSeats(): void
    {
        $booking = new Booking();
        $booking->setPrice('80.50');
        $booking->setSeats(3);

        self::assertSame('241.50', BookingAmounts::totalPaid($booking));
    }
}