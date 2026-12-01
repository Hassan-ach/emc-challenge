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
    private ?int $id = null;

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

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(int $id): static
    {
        $this->id = $id;

        return $this;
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
