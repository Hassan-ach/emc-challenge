<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'trip_stop')]
#[ORM\UniqueConstraint(name: 'uniq_trip_position', columns: ['trip_id', 'position'])]
#[ORM\Index(name: 'idx_trip_stop_city_scheduled', columns: ['city_id', 'scheduled_at'])]
class TripStop
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'stops')]
    #[ORM\JoinColumn(name: 'trip_id', nullable: false, onDelete: 'CASCADE')]
    private ?Trip $trip = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private ?int $position = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'city_id', nullable: false)]
    private ?City $city = null;

    #[ORM\Column(name: 'scheduled_at')]
    private ?\DateTimeImmutable $scheduledAt = null;

    #[ORM\Column(name: 'leg_to_next_km', type: Types::DECIMAL, precision: 8, scale: 2, nullable: true)]
    private ?string $legToNextKm = null;

    #[ORM\Column(name: 'leg_to_next_price', type: Types::DECIMAL, precision: 10, scale: 2, nullable: true)]
    private ?string $legToNextPrice = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTrip(): ?Trip
    {
        return $this->trip;
    }

    public function setTrip(?Trip $trip): static
    {
        $this->trip = $trip;

        return $this;
    }

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(int $position): static
    {
        $this->position = $position;

        return $this;
    }

    public function getCity(): ?City
    {
        return $this->city;
    }

    public function setCity(?City $city): static
    {
        $this->city = $city;

        return $this;
    }

    public function getScheduledAt(): ?\DateTimeImmutable
    {
        return $this->scheduledAt;
    }

    public function setScheduledAt(\DateTimeImmutable $scheduledAt): static
    {
        $this->scheduledAt = $scheduledAt->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function getLegToNextKm(): ?string
    {
        return $this->legToNextKm;
    }

    public function setLegToNextKm(?string $legToNextKm): static
    {
        $this->legToNextKm = $legToNextKm;

        return $this;
    }

    public function getLegToNextPrice(): ?string
    {
        return $this->legToNextPrice;
    }

    public function setLegToNextPrice(?string $legToNextPrice): static
    {
        $this->legToNextPrice = $legToNextPrice;

        return $this;
    }
}
