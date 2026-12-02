<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Admin;
use App\Entity\Trip;
use App\Entity\TripStop;
use App\Entity\User;
use App\Form\BookingType;
use App\Form\Data\BookingData;
use App\Security\Voter\TripVoter;
use App\Service\Booking\BookingService;
use App\Service\Money\Cents;
use App\Service\Review\ReviewService;
use App\Service\Trip\TripReadService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class TripController extends AbstractController
{
    #[Route('/trips/{id}', name: 'app_trip_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(
        Trip $trip,
        Request $request,
        TripReadService $reads,
        ReviewService $reviews,
        EntityManagerInterface $em,
    ): Response {
        $stops = $trip->getStops()->toArray();
        usort($stops, static fn ($a, $b): int => (int) $a->getPosition() <=> (int) $b->getPosition());

        $from = $request->query->getInt('from', 0);
        $to = $request->query->getInt('to', max(1, count($stops) - 1));
        if ($from >= $to) {
            $from = 0;
            $to = max(1, count($stops) - 1);
        }

        $bookingData = new BookingData();
        $bookingData->fromPosition = $from;
        $bookingData->toPosition = $to;
        $seatsAvailable = $reads->seatsAvailable($trip, $from, $to);
        $portionPrice = $reads->portionPrice($trip, $from, $to);
        $bookingTotalPrice = Cents::toDecimal(Cents::fromDecimal($portionPrice) * max(1, $bookingData->seats));
        $bookingForm = $this->createForm(BookingType::class, $bookingData, [
            'action' => $this->generateUrl('app_trip_book', ['id' => $trip->getId()]),
            'stop_choices' => $this->stopChoices($stops),
            'max_seats' => min(4, max(1, $seatsAvailable)),
        ]);

        $user = $this->getUser();
        $hasOverlappingBooking = $user instanceof User
            && $reads->passengerHasOverlappingBooking($user, $trip, $from, $to);

        $setting = $em->find(\App\Entity\PlatformSetting::class, 1);

        $mapStops = [];
        foreach ($stops as $stop) {
            $city = $stop->getCity();
            $mapStops[] = [
                'name' => $city?->getName(),
                'lat' => $city?->getLatitude(),
                'lng' => $city?->getLongitude(),
            ];
        }

        return $this->render('trip/show.html.twig', [
            'trip' => $trip,
            'stops' => $stops,
            'mapStops' => $mapStops,
            'bookingForm' => $bookingForm,
            'seatsAvailable' => $seatsAvailable,
            'portionPrice' => $portionPrice,
            'bookingTotalPrice' => $bookingTotalPrice,
            'bookingPanel' => $reads->bookingPanelData($trip),
            'fromPosition' => $from,
            'toPosition' => $to,
            'driverRating' => $trip->getDriver() !== null ? $reviews->ratingFor($trip->getDriver()) : null,
            'marginMinutes' => $setting?->getTimeMarginMinutes() ?? 15,
            'canBook' => $user instanceof User && $this->isGranted(TripVoter::BOOK, $trip),
            'hasOverlappingBooking' => $hasOverlappingBooking,
            'isAdmin' => $user instanceof Admin,
        ]);
    }

    #[Route('/trips/{id}/book', name: 'app_trip_book', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function book(Trip $trip, Request $request, BookingService $bookingService): Response
    {
        $this->denyAccessUnlessGranted(TripVoter::BOOK, $trip);

        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $stops = $trip->getStops()->toArray();
        usort($stops, static fn ($a, $b): int => (int) $a->getPosition() <=> (int) $b->getPosition());

        $data = new BookingData();
        $form = $this->createForm(BookingType::class, $data, [
            'stop_choices' => $this->stopChoices($stops),
            'max_seats' => 4,
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $bookingService->book($user, $trip, $data->fromPosition, $data->toPosition, $data->seats);
                $this->addFlash('success', 'flash.booking_confirmed');

                return $this->redirectToRoute('app_my_bookings');
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
        } else {
            foreach ($form->getErrors(true) as $error) {
                $this->addFlash('error', $error->getMessage());
            }
        }

        return $this->redirectToRoute('app_trip_show', [
            'id' => $trip->getId(),
            'from' => $data->fromPosition,
            'to' => $data->toPosition,
        ]);
    }

    /**
     * @param list<TripStop> $stops
     *
     * @return array<string, int>
     */
    private function stopChoices(array $stops): array
    {
        $choices = [];
        foreach ($stops as $stop) {
            $name = $stop->getCity()?->getName();
            if ($name === null || $name === '') {
                continue;
            }
            $choices[$name] = (int) $stop->getPosition();
        }

        return $choices;
    }
}
