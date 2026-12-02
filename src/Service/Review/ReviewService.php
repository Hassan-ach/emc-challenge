<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Review;
use App\Entity\User;
use App\Service\Trip\TripLifecycleService;
use Doctrine\ORM\EntityManagerInterface;

final class ReviewService
{
    private const MAX_COMMENT_LENGTH = 500;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TripLifecycleService $tripLifecycle,
    ) {
    }

    public function create(
        Booking $booking,
        User $author,
        int $rating,
        ?string $comment,
        ?\DateTimeImmutable $now = null,
    ): Review {
        $now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        if ($booking->getStatus() !== BookingStatus::Confirmed) {
            throw new \DomainException('Only a confirmed booking can be reviewed');
        }
        if (!$this->tripLifecycle->isCompleted($booking->getTrip(), $now)) {
            throw new \DomainException('The trip is not completed yet');
        }
        if ($rating < 1 || $rating > 5) {
            throw new \InvalidArgumentException('The rating must be between 1 and 5');
        }
        $comment = $comment === null ? null : trim($comment);
        if ($comment !== null && mb_strlen($comment) > self::MAX_COMMENT_LENGTH) {
            throw new \InvalidArgumentException('The comment is too long');
        }

        $target = $this->resolveTarget($booking, $author);

        $connection = $this->em->getConnection();
        $connection->beginTransaction();

        try {
            $existing = $connection->fetchOne(
                'SELECT id FROM review WHERE booking_id = ? AND author_id = ? FOR UPDATE',
                [$booking->getId(), $author->getId()]
            );
            if ($existing !== false) {
                throw new \DomainException('This author already reviewed this booking');
            }

            $review = new Review();
            $review->setBooking($booking);
            $review->setAuthor($author);
            $review->setTarget($target);
            $review->setRating($rating);
            $review->setComment($comment === '' ? null : $comment);
            $review->setCreatedAt($now);

            $this->em->persist($review);
            $this->em->flush();
            $connection->commit();

            return $review;
        } catch (\Throwable $exception) {
            $connection->rollBack();

            throw $exception;
        }
    }

    public function delete(Review $review): void
    {
        $this->em->remove($review);
        $this->em->flush();
    }

    public function ratingFor(User $target): ?RatingSummary
    {
        $row = $this->em->getConnection()->fetchAssociative(
            'SELECT ROUND(AVG(rating), 1) AS average, COUNT(*) AS count FROM review WHERE target_id = ?',
            [$target->getId()]
        );
        if ($row === false || (int) $row['count'] === 0) {
            return null;
        }

        return new RatingSummary(average: (float) $row['average'], count: (int) $row['count']);
    }

    private function resolveTarget(Booking $booking, User $author): User
    {
        $passenger = $booking->getPassenger();
        $driver = $booking->getTrip()->getDriver();
        $target = null;

        if ($passenger !== null && $passenger->getId() === $author->getId()) {
            $target = $driver;
        } elseif ($driver !== null && $driver->getId() === $author->getId()) {
            $target = $passenger;
        }

        if ($target === null) {
            throw new \DomainException('Only the passenger or the driver of this booking can review it');
        }

        return $target;
    }
}
