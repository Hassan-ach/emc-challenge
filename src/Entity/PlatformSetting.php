<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'platform_setting')]
class PlatformSetting
{
    #[ORM\Id]
    #[ORM\Column]
    private int $id = 1;

    #[ORM\Column(name: 'suggested_price_per_km', type: Types::DECIMAL, precision: 6, scale: 3)]
    private ?string $suggestedPricePerKm = null;

    #[ORM\Column(name: 'min_price_per_km', type: Types::DECIMAL, precision: 6, scale: 3)]
    private ?string $minPricePerKm = null;

    #[ORM\Column(name: 'max_price_per_km', type: Types::DECIMAL, precision: 6, scale: 3)]
    private ?string $maxPricePerKm = null;

    #[ORM\Column(name: 'time_margin_minutes', type: Types::SMALLINT)]
    private ?int $timeMarginMinutes = null;

    #[ORM\Column(name: 'auto_complete_after_minutes', type: Types::SMALLINT)]
    private ?int $autoCompleteAfterMinutes = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    public static function defaults(): self
    {
        $setting = new self();
        $setting->suggestedPricePerKm = '0.725';
        $setting->minPricePerKm = '0.250';
        $setting->maxPricePerKm = '1.200';
        $setting->timeMarginMinutes = 15;
        $setting->autoCompleteAfterMinutes = 120;
        $setting->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $setting;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSuggestedPricePerKm(): ?string
    {
        return $this->suggestedPricePerKm;
    }

    public function setSuggestedPricePerKm(string $suggestedPricePerKm): static
    {
        $this->suggestedPricePerKm = $suggestedPricePerKm;

        return $this;
    }

    public function getMinPricePerKm(): ?string
    {
        return $this->minPricePerKm;
    }

    public function setMinPricePerKm(string $minPricePerKm): static
    {
        $this->minPricePerKm = $minPricePerKm;

        return $this;
    }

    public function getMaxPricePerKm(): ?string
    {
        return $this->maxPricePerKm;
    }

    public function setMaxPricePerKm(string $maxPricePerKm): static
    {
        $this->maxPricePerKm = $maxPricePerKm;

        return $this;
    }

    public function getTimeMarginMinutes(): ?int
    {
        return $this->timeMarginMinutes;
    }

    public function setTimeMarginMinutes(int $timeMarginMinutes): static
    {
        $this->timeMarginMinutes = $timeMarginMinutes;

        return $this;
    }

    public function getAutoCompleteAfterMinutes(): ?int
    {
        return $this->autoCompleteAfterMinutes;
    }

    public function setAutoCompleteAfterMinutes(int $autoCompleteAfterMinutes): static
    {
        $this->autoCompleteAfterMinutes = $autoCompleteAfterMinutes;

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }
}
