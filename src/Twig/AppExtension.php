<?php

declare(strict_types=1);

namespace App\Twig;

use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class AppExtension extends AbstractExtension
{
    public function __construct(
        private readonly TranslatorInterface $translator,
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
        ];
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
