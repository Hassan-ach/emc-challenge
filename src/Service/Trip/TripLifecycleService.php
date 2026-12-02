<?php

declare(strict_types=1);

namespace App\Service\Trip;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\PlatformSetting;
use App\Entity\Trip;
use App\Entity\TripAdminLifecycle;
use App\Entity\TripStatus;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class TripLifecycleService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function complete(Trip $trip, User $actor, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'));

        if ($trip->getDriver()?->getId() !== $actor->getId()) {
            throw new \DomainException('Only the trip owner can complete the trip');
        }
        if ($trip->getStatus() !== TripStatus::Published) {
            throw new \DomainException('A cancelled trip cannot be completed');
        }
        if ($nowUtc < $trip->getDepartureAt()) {
            throw new \DomainException('The trip can only be completed after its departure');
        }

        $trip->setCompletedAt($nowUtc);
        $this->em->flush();
    }

    public function isCompleted(Trip $trip, ?\DateTimeImmutable $now = null): bool
    {
        if ($trip->getStatus() !== TripStatus::Published) {
            return false;
        }
        if ($trip->getCompletedAt() !== null) {
            return true;
        }

        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $graceEnd = $trip->getArrivalAt()->modify(sprintf(
            '+%d minutes',
            $this->autoCompleteAfterMinutes()
        ));

        return $now->setTimezone(new \DateTimeZone('UTC')) >= $graceEnd;
    }

    public function adminLifecycle(Trip $trip, ?\DateTimeImmutable $now = null): TripAdminLifecycle
    {
        if ($trip->getStatus() === TripStatus::Cancelled) {
            return TripAdminLifecycle::Cancelled;
        }
        if ($this->isCompleted($trip, $now)) {
            return TripAdminLifecycle::Finished;
        }

        return TripAdminLifecycle::Published;
    }

    public function assertEditable(Trip $trip): void
    {
        $hasConfirmedBookings = $this->em->getRepository(Booking::class)->count([
            'trip' => $trip,
            'status' => BookingStatus::Confirmed,
        ]) > 0;
        if ($hasConfirmedBookings) {
            throw new \DomainException('A trip with a confirmed reservation is immutable');
        }
    }

    public function republish(Trip $trip, User $actor, ?\DateTimeImmutable $now = null): void
    {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        if ($trip->getDriver()?->getId() !== $actor->getId()) {
            throw new \DomainException('Only the trip owner can republish it');
        }
        if ($trip->getStatus() !== TripStatus::Cancelled) {
            throw new \DomainException('Only a cancelled trip can be republished');
        }
        if ($trip->getCompletedAt() !== null) {
            throw new \DomainException('A completed trip cannot be republished');
        }
        if ($trip->getDepartureAt() < $now) {
            throw new \DomainException('A trip whose departure has passed cannot be republished');
        }

        $trip->setStatus(TripStatus::Published);
        $this->em->flush();
    }

    private function autoCompleteAfterMinutes(): int
    {
        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting === null) {
            throw new \RuntimeException('Platform settings are missing');
        }

        return $setting->getAutoCompleteAfterMinutes();
    }
}
