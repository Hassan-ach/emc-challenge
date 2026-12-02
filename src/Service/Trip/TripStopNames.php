<?php

declare(strict_types=1);

namespace App\Service\Trip;

use App\Entity\Booking;
use App\Entity\Trip;

final class TripStopNames
{
    public static function cityAt(Trip $trip, int $position): ?string
    {
        foreach ($trip->getStops() as $stop) {
            if ((int) $stop->getPosition() === $position) {
                return $stop->getCity()?->getName();
            }
        }

        return null;
    }

    public static function formatRoute(Trip $trip, int $fromPosition, int $toPosition): string
    {
        $from = self::cityAt($trip, $fromPosition) ?? '—';
        $to = self::cityAt($trip, $toPosition) ?? '—';

        return $from.' → '.$to;
    }

    public static function formatBookingRoute(Booking $booking): string
    {
        $trip = $booking->getTrip();
        if ($trip === null) {
            return '—';
        }

        return self::formatRoute(
            $trip,
            (int) $booking->getFromPosition(),
            (int) $booking->getToPosition()
        );
    }
}