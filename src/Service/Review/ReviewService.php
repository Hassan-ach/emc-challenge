<?php

declare(strict_types=1);

namespace App\Service\Review;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Review;
use App\Entity\User;
use App\Service\Trip\TripLifecycleService;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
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
        $this->assertNotAlreadyReviewed($booking, $author);

        $review = new Review();
        $review->setBooking($booking);
        $review->setAuthor($author);
        $review->setTarget($target);
        $review->setRating($rating);
        $review->setComment($comment === '' ? null : $comment);

        $this->em->persist($review);
        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            $this->em->detach($review);

            throw new \DomainException('This author already reviewed this booking');
        }

        return $review;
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

        if ($passenger !== null && $passenger->getId() === $author->getId()) {
            return $driver;
        }
        if ($driver !== null && $driver->getId() === $author->getId()) {
            return $passenger;
        }

        throw new \DomainException('Only the passenger or the driver of this booking can review it');
    }

    private function assertNotAlreadyReviewed(Booking $booking, User $author): void
    {
        $existing = $this->em->getRepository(Review::class)->findOneBy(['booking' => $booking, 'author' => $author]);
        if ($existing !== null) {
            throw new \DomainException('This author already reviewed this booking');
        }
    }
}
