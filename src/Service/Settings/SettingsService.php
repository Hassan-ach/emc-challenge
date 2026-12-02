<?php

declare(strict_types=1);

namespace App\Service\Settings;

use App\Entity\PlatformSetting;
use App\Service\Money\Cents;
use Doctrine\ORM\EntityManagerInterface;

final class SettingsService
{
    private const MAX_PRICE_PER_KM_MILLIMES = 999_999;
    private const PRICE_SCALE = 3;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function update(
        string $suggestedPricePerKm,
        string $minPricePerKm,
        string $maxPricePerKm,
        int $timeMarginMinutes,
        int $autoCompleteAfterMinutes,
        ?\DateTimeImmutable $now = null,
    ): PlatformSetting {
        $suggested = $this->requirePrice($suggestedPricePerKm, 'The suggested price per km must be positive');
        $min = $this->requirePrice($minPricePerKm, 'The minimum price per km must be positive');
        $max = $this->requirePrice($maxPricePerKm, 'The maximum price per km must be positive');
        if (Cents::fromDecimalToMillimes($min) >= Cents::fromDecimalToMillimes($max)) {
            throw new \DomainException('The minimum price per km cannot reach the maximum');
        }
        if ($timeMarginMinutes < 0) {
            throw new \InvalidArgumentException('The display margin must be at least 0 minutes');
        }
        if ($autoCompleteAfterMinutes < 0) {
            throw new \InvalidArgumentException('The automatic completion delay must be at least 0 minutes');
        }

        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting === null) {
            throw new \RuntimeException('Platform settings are missing');
        }

        $setting->setSuggestedPricePerKm($suggested);
        $setting->setMinPricePerKm($min);
        $setting->setMaxPricePerKm($max);
        $setting->setTimeMarginMinutes($timeMarginMinutes);
        $setting->setAutoCompleteAfterMinutes($autoCompleteAfterMinutes);
        $setting->setUpdatedAt($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        $this->em->flush();

        return $setting;
    }

    private function requirePrice(string $value, string $message): string
    {
        try {
            $millimes = Cents::fromDecimalToMillimes($value);
        } catch (\InvalidArgumentException) {
            throw new \InvalidArgumentException('Prices per km must be numeric');
        }
        if ($millimes <= 0) {
            throw new \InvalidArgumentException($message);
        }
        if ($millimes > self::MAX_PRICE_PER_KM_MILLIMES) {
            throw new \InvalidArgumentException('Prices per km must hold at most 999.999 MAD');
        }

        return number_format($millimes / 1000, self::PRICE_SCALE, '.', '');
    }
}
