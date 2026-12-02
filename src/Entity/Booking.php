<?php

declare(strict_types=1);

namespace App\Entity;

use App\Service\Trip\TripStopNames;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'booking')]
#[ORM\Index(name: 'idx_booking_trip_status', columns: ['trip_id', 'status'])]
#[ORM\Index(name: 'idx_booking_passenger', columns: ['passenger_id'])]
class Booking
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'bookings')]
    #[ORM\JoinColumn(name: 'trip_id', nullable: false)]
    private ?Trip $trip = null;

    #[ORM\ManyToOne(inversedBy: 'bookings')]
    #[ORM\JoinColumn(name: 'passenger_id', nullable: false)]
    private ?User $passenger = null;

    #[ORM\Column(name: 'from_position', type: Types::SMALLINT)]
    private ?int $fromPosition = null;

    #[ORM\Column(name: 'to_position', type: Types::SMALLINT)]
    private ?int $toPosition = null;

    #[ORM\Column(type: Types::SMALLINT)]
    private ?int $seats = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    private ?string $price = null;

    #[ORM\Column(nullable: true, length: 20, enumType: BookingStatus::class)]
    private BookingStatus $status = BookingStatus::Confirmed;

    #[ORM\Column(name: 'cancelled_by', nullable: true, length: 20, enumType: CancelledBy::class)]
    private ?CancelledBy $cancelledBy = null;

    #[ORM\Column(name: 'cancelled_at', nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\OneToOne(mappedBy: 'booking', targetEntity: Payment::class)]
    private ?Payment $payment = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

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

    public function getPassenger(): ?User
    {
        return $this->passenger;
    }

    public function setPassenger(?User $passenger): static
    {
        $this->passenger = $passenger;

        return $this;
    }

    public function getFromPosition(): ?int
    {
        return $this->fromPosition;
    }

    public function setFromPosition(int $fromPosition): static
    {
        $this->fromPosition = $fromPosition;

        return $this;
    }

    public function getToPosition(): ?int
    {
        return $this->toPosition;
    }

    public function setToPosition(int $toPosition): static
    {
        $this->toPosition = $toPosition;

        return $this;
    }

    public function getSeats(): ?int
    {
        return $this->seats;
    }

    public function setSeats(int $seats): static
    {
        $this->seats = $seats;

        return $this;
    }

    public function getPrice(): ?string
    {
        return $this->price;
    }

    public function setPrice(string $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getStatus(): BookingStatus
    {
        return $this->status;
    }

    public function setStatus(BookingStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCancelledBy(): ?CancelledBy
    {
        return $this->cancelledBy;
    }

    public function setCancelledBy(?CancelledBy $cancelledBy): static
    {
        $this->cancelledBy = $cancelledBy;

        return $this;
    }

    public function getCancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function setCancelledAt(?\DateTimeImmutable $cancelledAt): static
    {
        $this->cancelledAt = $cancelledAt === null ? null : $cancelledAt->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getPayment(): ?Payment
    {
        return $this->payment;
    }

    public function getItinerary(): string
    {
        return TripStopNames::formatBookingRoute($this);
    }
}
