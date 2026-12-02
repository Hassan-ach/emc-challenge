<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\ORM\Events;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'trip')]
#[ORM\Index(name: 'idx_trip_status_departure', columns: ['status', 'departure_at'])]
#[ORM\Index(name: 'idx_trip_driver', columns: ['driver_id'])]
class Trip
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'trips')]
    #[ORM\JoinColumn(name: 'driver_id', nullable: false)]
    private ?User $driver = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'vehicle_id', nullable: false)]
    private ?Vehicle $vehicle = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'departure_city_id', nullable: false)]
    private ?City $departureCity = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'arrival_city_id', nullable: false)]
    private ?City $arrivalCity = null;

    #[ORM\Column(name: 'departure_at')]
    private ?\DateTimeImmutable $departureAt = null;

    #[ORM\Column(name: 'arrival_at')]
    private ?\DateTimeImmutable $arrivalAt = null;

    #[ORM\Column(name: 'total_km', type: Types::DECIMAL, precision: 8, scale: 2)]
    private ?string $totalKm = null;

    #[ORM\Column(name: 'price_per_seat', type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $pricePerSeat = null;

    #[ORM\Column(name: 'price_per_km', type: Types::DECIMAL, precision: 6, scale: 3)]
    private ?string $pricePerKm = null;

    #[ORM\Column(name: 'seats_offered', type: Types::SMALLINT)]
    private ?int $seatsOffered = null;

    #[ORM\Column(length: 20, enumType: TripStatus::class)]
    private TripStatus $status = TripStatus::Published;

    #[ORM\Column(name: 'completed_at', nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(name: 'route_geometry', type: Types::JSON, nullable: true)]
    private ?array $routeGeometry = null;

    #[ORM\Column(name: 'distance_estimated')]
    private bool $distanceEstimated = false;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\OneToMany(mappedBy: 'trip', targetEntity: TripStop::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    private Collection $stops;

    #[ORM\OneToMany(mappedBy: 'trip', targetEntity: Booking::class)]
    private Collection $bookings;

    public function __construct()
    {
        $this->stops = new ArrayCollection();
        $this->bookings = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDriver(): ?User
    {
        return $this->driver;
    }

    public function setDriver(?User $driver): static
    {
        $this->driver = $driver;

        return $this;
    }

    public function getVehicle(): ?Vehicle
    {
        return $this->vehicle;
    }

    public function setVehicle(?Vehicle $vehicle): static
    {
        $this->vehicle = $vehicle;

        return $this;
    }

    public function getDepartureCity(): ?City
    {
        return $this->departureCity;
    }

    public function setDepartureCity(?City $departureCity): static
    {
        $this->departureCity = $departureCity;

        return $this;
    }

    public function getArrivalCity(): ?City
    {
        return $this->arrivalCity;
    }

    public function setArrivalCity(?City $arrivalCity): static
    {
        $this->arrivalCity = $arrivalCity;

        return $this;
    }

    public function getDepartureAt(): ?\DateTimeImmutable
    {
        return $this->departureAt;
    }

    public function setDepartureAt(\DateTimeImmutable $departureAt): static
    {
        $this->departureAt = self::toUtc($departureAt);

        return $this;
    }

    public function getArrivalAt(): ?\DateTimeImmutable
    {
        return $this->arrivalAt;
    }

    public function setArrivalAt(\DateTimeImmutable $arrivalAt): static
    {
        $this->arrivalAt = self::toUtc($arrivalAt);

        return $this;
    }

    public function getTotalKm(): ?string
    {
        return $this->totalKm;
    }

    public function setTotalKm(string $totalKm): static
    {
        $this->totalKm = $totalKm;

        return $this;
    }

    public function getPricePerSeat(): ?string
    {
        return $this->pricePerSeat;
    }

    public function setPricePerSeat(string $pricePerSeat): static
    {
        $this->pricePerSeat = $pricePerSeat;

        return $this;
    }

    public function getPricePerKm(): ?string
    {
        return $this->pricePerKm;
    }

    public function setPricePerKm(string $pricePerKm): static
    {
        $this->pricePerKm = $pricePerKm;

        return $this;
    }

    public function getSeatsOffered(): ?int
    {
        return $this->seatsOffered;
    }

    public function setSeatsOffered(int $seatsOffered): static
    {
        $this->seatsOffered = $seatsOffered;

        return $this;
    }

    public function getStatus(): TripStatus
    {
        return $this->status;
    }

    public function setStatus(TripStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeImmutable $completedAt): static
    {
        $this->completedAt = $completedAt === null ? null : self::toUtc($completedAt);

        return $this;
    }

    public function getRouteGeometry(): ?array
    {
        return $this->routeGeometry;
    }

    public function setRouteGeometry(?array $routeGeometry): static
    {
        $this->routeGeometry = $routeGeometry;

        return $this;
    }

    public function isDistanceEstimated(): bool
    {
        return $this->distanceEstimated;
    }

    public function setDistanceEstimated(bool $distanceEstimated): static
    {
        $this->distanceEstimated = $distanceEstimated;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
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

    /** @return Collection<int, TripStop> */
    public function getStops(): Collection
    {
        return $this->stops;
    }

    public function addStop(TripStop $stop): static
    {
        if (!$this->stops->contains($stop)) {
            $this->stops->add($stop);
            $stop->setTrip($this);
        }

        return $this;
    }

    public function removeStop(TripStop $stop): static
    {
        if ($this->stops->removeElement($stop)) {
            if ($stop->getTrip() === $this) {
                $stop->setTrip(null);
            }
        }

        return $this;
    }

    /** @return Collection<int, Booking> */
    public function getBookings(): Collection
    {
        return $this->bookings;
    }

    public function addBooking(Booking $booking): static
    {
        if (!$this->bookings->contains($booking)) {
            $this->bookings->add($booking);
            $booking->setTrip($this);
        }

        return $this;
    }

    public function removeBooking(Booking $booking): static
    {
        if ($this->bookings->removeElement($booking)) {
            if ($booking->getTrip() === $this) {
                $booking->setTrip(null);
            }
        }

        return $this;
    }

    #[ORM\PreUpdate]
    public function stampUpdatedAt(): void
    {
        $this->updatedAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    private static function toUtc(\DateTimeImmutable $dateTime): \DateTimeImmutable
    {
        return $dateTime->setTimezone(new \DateTimeZone('UTC'));
    }

    public function __toString(): string
    {
        $from = $this->departureCity?->getName() ?? '?';
        $to = $this->arrivalCity?->getName() ?? '?';

        return sprintf('%s → %s', $from, $to);
    }
}
