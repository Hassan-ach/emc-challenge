<?php

declare(strict_types=1);

namespace App\Tests\Service\Review;

use App\Entity\Booking;
use App\Entity\BookingStatus;
use App\Entity\Review;
use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Booking\BookingService;
use App\Service\Routing\RoutePlan;
use App\Service\Routing\TripPreviewService;
use App\Service\Review\ReviewService;
use App\Service\Trip\TripLifecycleService;
use App\Service\Trip\TripCreationService;
use App\Tests\Support\FakeOsrmClient;
use App\Tests\Support\InMemoryCache;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class ReviewServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ReviewService $service;
    private BookingService $bookingService;
    private TripCreationService $creation;
    private \DateTimeImmutable $now;
    private User $driver;
    private User $passenger;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $this->em = $container->get(EntityManagerInterface::class);
        $this->service = new ReviewService($this->em, new TripLifecycleService($this->em));
        $this->bookingService = $container->get(BookingService::class);
        $this->now = new \DateTimeImmutable('2026-12-11 12:00:00', new \DateTimeZone('UTC'));

        $this->seedSettings();
        $this->creation = new TripCreationService(
            new TripPreviewService(
                new FakeOsrmClient(new RoutePlan(200_000, [200_000], null, false)),
                new InMemoryCache()
            ),
            $this->em,
            new TripLifecycleService($this->em)
            );
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
    }

    public function testPassengerReviewsTheDriverOnACompletedTrip(): void
    {
        $booking = $this->completedBooking();

        $review = $this->service->create($booking, $this->passenger, 5, 'Great ride', $this->now);

        self::assertSame(5, $review->getRating());
        self::assertSame('Great ride', $review->getComment());
        self::assertSame($this->driver->getId(), $review->getTarget()?->getId());
        self::assertSame($this->passenger->getId(), $review->getAuthor()?->getId());
    }

    public function testDriverReviewsThePassenger(): void
    {
        $booking = $this->completedBooking();

        $review = $this->service->create($booking, $this->driver, 4, null, $this->now);

        self::assertSame(4, $review->getRating());
        self::assertNull($review->getComment());
        self::assertSame($this->passenger->getId(), $review->getTarget()?->getId());
    }

    public function testRefusesASecondReviewByTheSameAuthor(): void
    {
        $booking = $this->completedBooking();
        $this->service->create($booking, $this->passenger, 5, null, $this->now);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('This author already reviewed this booking');
        $this->service->create($booking, $this->passenger, 3, null, $this->now);
    }

    public function testRefusesAReviewOnACancelledBooking(): void
    {
        $booking = $this->completedBooking();
        $booking->setStatus(BookingStatus::Cancelled);
        $this->em->flush();

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only a confirmed booking can be reviewed');
        $this->service->create($booking, $this->passenger, 5, null, $this->now);
    }

    public function testRefusesAReviewBeforeCompletion(): void
    {
        $booking = $this->confirmedBooking('not-completed@example.com');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The trip is not completed yet');
        $this->service->create(
            $booking,
            $this->passenger,
            5,
            null,
            new \DateTimeImmutable('2026-12-10 10:00:00', new \DateTimeZone('UTC'))
        );
    }

    public function testAllowsAReviewOnceTheGracePeriodElapsed(): void
    {
        $booking = $this->confirmedBooking('grace@example.com');
        $trip = $booking->getTrip();
        $trip->setDepartureAt(new \DateTimeImmutable('2026-12-11 08:00:00', new \DateTimeZone('UTC')));
        $trip->setArrivalAt(new \DateTimeImmutable('2026-12-11 12:00:00', new \DateTimeZone('UTC')));
        foreach ($trip->getStops() as $stop) {
            $stop->setScheduledAt(new \DateTimeImmutable('2026-12-11 09:00:00', new \DateTimeZone('UTC')));
        }
        $this->em->flush();

        $review = $this->service->create(
            $booking,
            $this->passenger,
            4,
            null,
            new \DateTimeImmutable('2026-12-11 13:30:00', new \DateTimeZone('UTC'))
        );

        self::assertSame(4, $review->getRating());
    }

    public function testRefusesAReviewByAnOutsider(): void
    {
        $booking = $this->completedBooking();
        $outsider = $this->passenger('outsider@example.com');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Only the passenger or the driver of this booking can review it');
        $this->service->create($booking, $outsider, 5, null, $this->now);
    }

    public function testRefusesAnInvalidRating(): void
    {
        $booking = $this->completedBooking();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The rating must be between 1 and 5');
        $this->service->create($booking, $this->passenger, 0, null, $this->now);
    }

    public function testRefusesARatingAboveFive(): void
    {
        $booking = $this->completedBooking();

        $this->expectException(\InvalidArgumentException::class);
        $this->service->create($booking, $this->passenger, 6, null, $this->now);
    }

    public function testRefusesATooLongComment(): void
    {
        $booking = $this->completedBooking();

        $this->expectException(\InvalidArgumentException::class);
        $this->service->create($booking, $this->passenger, 4, str_repeat('a', 501), $this->now);
    }

    public function testRatingSummaryAggregatesReviewsForATarget(): void
    {
        $first = $this->completedBooking('agg-first@example.com', 'shared-driver@example.com');
        $firstPassenger = $this->passenger;
        $second = $this->completedBooking('agg-second@example.com', 'shared-driver@example.com');
        $secondPassenger = $this->passenger;
        $this->service->create($first, $firstPassenger, 4, null, $this->now);
        $this->service->create($second, $secondPassenger, 5, null, $this->now);

        $summary = $this->service->ratingFor($first->getTrip()->getDriver());

        self::assertSame(4.5, $summary->average);
        self::assertSame(2, $summary->count);
    }

    public function testRatingSummaryIsNullWithoutReviews(): void
    {
        $stranger = $this->passenger('no-reviews@example.com');

        self::assertNull($this->service->ratingFor($stranger));
    }

    public function testAllowsAReviewExactlyAtTheGraceEnd(): void
    {
        $booking = $this->confirmedBooking('grace-exact@example.com');

        $review = $this->service->create(
            $booking,
            $this->passenger,
            4,
            null,
            new \DateTimeImmutable('2026-12-10 12:00:00', new \DateTimeZone('UTC'))
        );

        self::assertSame(4, $review->getRating());
    }

    public function testRefusesAReviewOneMinuteBeforeTheGraceEnd(): void
    {
        $booking = $this->confirmedBooking('grace-before@example.com');

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('The trip is not completed yet');
        $this->service->create(
            $booking,
            $this->passenger,
            4,
            null,
            new \DateTimeImmutable('2026-12-10 11:59:00', new \DateTimeZone('UTC'))
        );
    }

    public function testDeleteRemovesTheReview(): void
    {
        $booking = $this->completedBooking('review-delete@example.com');
        $review = $this->service->create($booking, $this->passenger, 5, null, $this->now);
        $id = $review->getId();

        $this->service->delete($review);

        self::assertNull($this->em->find(Review::class, $id));
    }

    private function completedBooking(string $email = 'reviewer@example.com', ?string $driverEmail = null): Booking
    {
        $booking = $this->confirmedBooking($email, $driverEmail);
        $booking->getTrip()->setCompletedAt(new \DateTimeImmutable('2026-12-11 11:00:00', new \DateTimeZone('UTC')));
        $this->em->flush();

        return $booking;
    }

    private function confirmedBooking(string $email, ?string $driverEmail = null): Booking
    {
        $this->driver = $this->passenger($driverEmail ?? 'review-driver-'.md5($email).'@example.com');
        $vehicle = new Vehicle();
        $vehicle->setOwner($this->driver);
        $vehicle->setBrand('Dacia');
        $vehicle->setModel('Logan');
        $vehicle->setPlate(substr(md5($email), 0, 8));
        $vehicle->setSeats(4);
        $this->em->persist($vehicle);
        $this->em->flush();

        $trip = $this->creation->create(
            driver: $this->driver,
            vehicle: $vehicle,
            departureCity: $this->city('Casablanca-RV'),
            arrivalCity: $this->city('Rabat-RV'),
            intermediateCities: [],
            departureAt: new \DateTimeImmutable('2026-12-10 08:00:00', new \DateTimeZone('UTC')),
            arrivalAt: new \DateTimeImmutable('2026-12-10 11:00:00', new \DateTimeZone('UTC')),
            seatsOffered: 1,
            pricePerSeat: '80.00'
        );

        $this->passenger = $this->passenger($email);

        return $this->bookingService->book(
            $this->passenger,
            $trip,
            0,
            1,
            1,
            new \DateTimeImmutable('2026-12-09 12:00:00', new \DateTimeZone('UTC'))
        );
    }

    private function seedSettings(): void
    {
        $setting = $this->em->find(PlatformSetting::class, 1);
        if ($setting !== null) {
            return;
        }
        $setting = new PlatformSetting();
        $setting->setSuggestedPricePerKm('0.30');
        $setting->setMinPricePerKm('0.10');
        $setting->setMaxPricePerKm('1.00');
        $setting->setTimeMarginMinutes(15);
        $setting->setAutoCompleteAfterMinutes(60);
        $setting->setUpdatedAt($this->now);
        $this->em->persist($setting);
        $this->em->flush();
    }

    private function city(string $name): City
    {
        $city = $this->em->getRepository(City::class)->findOneBy(['name' => $name]);
        if ($city === null) {
            $city = new City();
            $city->setName($name);
            $city->setLatitude('33.5');
            $city->setLongitude('-7.6');
            $this->em->persist($city);
            $this->em->flush();
        }

        return $city;
    }

    private function passenger(string $email): User
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User();
            $user->setEmail($email);
            $user->setFirstName('Review');
            $user->setLastName('Tester');
            $user->setPassword('irrelevant');
            $this->em->persist($user);
            $this->em->flush();
        }

        return $user;
    }
}
