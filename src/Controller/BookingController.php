<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\User;
use App\Security\Voter\BookingVoter;
use App\Service\Booking\CancellationService;
use App\Service\Trip\TripLifecycleService;
use App\Service\Trip\TripReadService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class BookingController extends AbstractController
{
    #[Route('/my-bookings', name: 'app_my_bookings', methods: ['GET'])]
    public function index(
        TripReadService $reads,
        CancellationService $cancellations,
        TripLifecycleService $lifecycle,
    ): Response {
        $user = $this->currentUser();
        $bookings = $reads->bookingsOf($user);
        $previews = [];
        foreach ($bookings as $booking) {
            $previews[$booking->getId()] = $cancellations->previewPassengerRefund($booking);
        }

        return $this->render('booking/index.html.twig', [
            'bookings' => $bookings,
            'previews' => $previews,
            'lifecycle' => $lifecycle,
            'reviewedIds' => $reads->authoredReviewIds($user),
        ]);
    }

    #[Route('/bookings/{id}/cancel', name: 'app_booking_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(Booking $booking, Request $request, CancellationService $cancellations): Response
    {
        $this->denyAccessUnlessGranted(BookingVoter::CANCEL, $booking);
        if (!$this->isCsrfTokenValid('cancel_booking_'.$booking->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $cancellations->cancelByPassenger($booking, $this->currentUser());
            $this->addFlash('success', 'flash.booking_cancelled');
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_my_bookings');
    }

    private function currentUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }
}
