<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Booking;
use App\Entity\Trip;
use Symfony\Component\Security\Core\User\UserInterface;
use App\Service\Booking\BookingAmounts;
use App\Service\Trip\TripStopNames;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AppExtension extends AbstractExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly NavAccount $navAccount,
    ) {
    }

    public const DISPLAY_TIMEZONE = 'Africa/Casablanca';

    public function getFilters(): array
    {
        return [
            new TwigFilter('casablanca', $this->casablanca(...)),
            new TwigFilter('mad', $this->mad(...)),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('stop_time', $this->stopTime(...)),
            new TwigFunction('trip_route', $this->tripRoute(...)),
            new TwigFunction('booking_route', $this->bookingRoute(...)),
            new TwigFunction('booking_total_paid', $this->bookingTotalPaid(...)),
            new TwigFunction('booking_unit_price', $this->bookingUnitPrice(...)),
            new TwigFunction('nav_account_label', $this->navAccountLabel(...)),
        ];
    }

    public function navAccountLabel(?UserInterface $user): ?string
    {
        if ($user === null) {
            return null;
        }

        return $this->navAccount->label($user);
    }

    public function tripRoute(Trip $trip, int $fromPosition, int $toPosition): string
    {
        return TripStopNames::formatRoute($trip, $fromPosition, $toPosition);
    }

    public function bookingRoute(Booking $booking): string
    {
        return TripStopNames::formatBookingRoute($booking);
    }

    public function bookingTotalPaid(Booking $booking): ?string
    {
        return BookingAmounts::totalPaid($booking);
    }

    public function bookingUnitPrice(Booking $booking): ?string
    {
        return BookingAmounts::unitPrice($booking);
    }

    public function casablanca(\DateTimeInterface $dateTime, string $format = 'd/m/Y H:i'): string
    {
        return \DateTimeImmutable::createFromInterface($dateTime)
            ->setTimezone(new \DateTimeZone(self::DISPLAY_TIMEZONE))
            ->format($format);
    }

    public function mad(string|int|float|null $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        return number_format((float) $amount, 2, ',', ' ').' MAD';
    }

    public function stopTime(\DateTimeInterface $dateTime, bool $exact, int $marginMinutes): string
    {
        $clock = $this->casablanca($dateTime, 'H:i');
        if ($exact) {
            return $clock;
        }

        return $this->translator->trans('time.approx', [
            '%time%' => $clock,
            '%margin%' => $marginMinutes,
        ]);
    }
}
