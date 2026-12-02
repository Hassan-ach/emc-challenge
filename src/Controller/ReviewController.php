<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\User;
use App\Form\Data\ReviewData;
use App\Form\ReviewType;
use App\Security\Voter\BookingVoter;
use App\Service\Review\ReviewService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class ReviewController extends AbstractController
{
    #[Route('/bookings/{id}/review', name: 'app_review_new', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function new(Booking $booking, Request $request, ReviewService $reviews): Response
    {
        $this->denyAccessUnlessGranted(BookingVoter::REVIEW, $booking);
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $data = new ReviewData();
        $form = $this->createForm(ReviewType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $reviews->create($booking, $user, $data->rating, $data->comment);
                $this->addFlash('success', 'Avis enregistré. Merci.');

                return $this->redirectToRoute('app_my_bookings');
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('review/new.html.twig', [
            'form' => $form,
            'booking' => $booking,
        ]);
    }
}
