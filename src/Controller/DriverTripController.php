<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\Trip;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Service\Money\Cents;
use App\Form\Data\TripPublishData;
use App\Form\TripPublishType;
use App\Security\Voter\TripVoter;
use App\Service\Booking\CancellationService;
use App\Service\Trip\TripCreationService;
use App\Service\Trip\TripLifecycleService;
use App\Service\Trip\TripReadService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/driver/trips')]
final class DriverTripController extends AbstractController
{
    #[Route('', name: 'app_driver_trips', methods: ['GET'])]
    public function index(TripReadService $reads, TripLifecycleService $lifecycle): Response
    {
        return $this->render('driver/index.html.twig', [
            'trips' => $reads->tripsDrivenBy($this->currentUser()),
            'lifecycle' => $lifecycle,
            'reads' => $reads,
        ]);
    }

    #[Route('/new', name: 'app_driver_trip_new', methods: ['GET', 'POST'])]
    public function new(Request $request, TripCreationService $creation, EntityManagerInterface $em): Response
    {
        return $this->handlePublish($request, $creation, $em, null);
    }

    #[Route('/{id}/edit', name: 'app_driver_trip_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        Trip $trip,
        Request $request,
        TripCreationService $creation,
        EntityManagerInterface $em,
        TripReadService $reads,
    ): Response {
        $this->denyAccessUnlessGranted(TripVoter::EDIT, $trip);
        if ($reads->hasConfirmedBookings($trip)) {
            $this->addFlash('error', 'Ce trajet a déjà une réservation confirmée : il n’est plus modifiable.');

            return $this->redirectToRoute('app_driver_trips');
        }

        return $this->handlePublish($request, $creation, $em, $trip);
    }

    #[Route('/{id}/cancel', name: 'app_driver_trip_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(Trip $trip, Request $request, CancellationService $cancellations): Response
    {
        $this->denyAccessUnlessGranted(TripVoter::CANCEL, $trip);
        $this->assertCsrf('cancel_trip_'.$trip->getId(), $request);

        try {
            $cancellations->cancelTrip($trip, $this->currentUser());
            $this->addFlash('success', 'Trajet annulé. Les passagers sont remboursés intégralement.');
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_driver_trips');
    }

    #[Route('/{id}/complete', name: 'app_driver_trip_complete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function complete(Trip $trip, Request $request, TripLifecycleService $lifecycle): Response
    {
        $this->denyAccessUnlessGranted(TripVoter::COMPLETE, $trip);
        $this->assertCsrf('complete_trip_'.$trip->getId(), $request);

        try {
            $lifecycle->complete($trip, $this->currentUser());
            $this->addFlash('success', 'Trajet marqué comme terminé.');
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_driver_trips');
    }

    #[Route('/{id}/republish', name: 'app_driver_trip_republish', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function republish(Trip $trip, Request $request, TripLifecycleService $lifecycle): Response
    {
        $this->denyAccessUnlessGranted(TripVoter::REPUBLISH, $trip);
        $this->assertCsrf('republish_trip_'.$trip->getId(), $request);

        try {
            $lifecycle->republish($trip, $this->currentUser());
            $this->addFlash('success', 'Trajet republié.');
        } catch (\DomainException|\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute('app_driver_trips');
    }

    #[Route('/{id}/manifest', name: 'app_driver_trip_manifest', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function manifest(Trip $trip, TripReadService $reads): Response
    {
        $this->denyAccessUnlessGranted(TripVoter::MANIFEST, $trip);

        return $this->render('driver/manifest.html.twig', [
            'trip' => $trip,
            'bookings' => $reads->confirmedBookingsFor($trip),
        ]);
    }

    private function handlePublish(
        Request $request,
        TripCreationService $creation,
        EntityManagerInterface $em,
        ?Trip $trip,
    ): Response {
        $user = $this->currentUser();
        $data = new TripPublishData();
        if ($trip !== null) {
            $this->hydrateFromTrip($data, $trip);
        } else {
            $data->intermediateCities = [null];
        }

        $form = $this->createForm(TripPublishType::class, $data, ['driver' => $user]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $intermediates = array_values(array_filter(
                $data->intermediateCities,
                static fn (?City $city): bool => $city !== null
            ));
            if (!$data->vehicle instanceof Vehicle
                || !$data->departureCity instanceof City
                || !$data->arrivalCity instanceof City
                || !$data->departureAt instanceof \DateTimeImmutable
                || !$data->arrivalAt instanceof \DateTimeImmutable
            ) {
                $form->addError(new FormError('Tous les champs obligatoires du trajet doivent être remplis.'));
            } else {
            try {
                if ($trip === null) {
                    $trip = $creation->create(
                        $user,
                        $data->vehicle,
                        $data->departureCity,
                        $data->arrivalCity,
                        $intermediates,
                        $data->departureAt,
                        $data->arrivalAt,
                        $data->seatsOffered,
                        $this->normalizePrice($data->pricePerSeat),
                    );
                    $this->addFlash('success', 'Trajet publié.');
                } else {
                    $creation->edit(
                        $trip,
                        $user,
                        $data->vehicle,
                        $data->departureCity,
                        $data->arrivalCity,
                        $intermediates,
                        $data->departureAt,
                        $data->arrivalAt,
                        $data->seatsOffered,
                        $this->normalizePrice($data->pricePerSeat),
                    );
                    $this->addFlash('success', 'Trajet mis à jour.');
                }

                return $this->redirectToRoute('app_driver_trips');
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
            }
        }

        $setting = $em->find(\App\Entity\PlatformSetting::class, 1);

        return $this->render('driver/form.html.twig', [
            'form' => $form,
            'trip' => $trip,
            'suggestedRate' => $setting?->getSuggestedPricePerKm() ?? '0.725',
            'title' => $trip === null ? 'Publier un trajet' : 'Modifier le trajet',
        ]);
    }

    private function hydrateFromTrip(TripPublishData $data, Trip $trip): void
    {
        $data->vehicle = $trip->getVehicle();
        $data->departureCity = $trip->getDepartureCity();
        $data->arrivalCity = $trip->getArrivalCity();
        $data->departureAt = $trip->getDepartureAt();
        $data->arrivalAt = $trip->getArrivalAt();
        $data->seatsOffered = (int) $trip->getSeatsOffered();
        $data->pricePerSeat = (string) $trip->getPricePerSeat();
        $stops = $trip->getStops()->toArray();
        usort($stops, static fn ($a, $b): int => (int) $a->getPosition() <=> (int) $b->getPosition());
        $middle = array_slice($stops, 1, -1);
        $data->intermediateCities = array_map(static fn ($stop) => $stop->getCity(), $middle);
        if ($data->intermediateCities === []) {
            $data->intermediateCities = [null];
        }
    }

    private function normalizePrice(string $price): string
    {
        $normalized = str_replace([',', ' '], ['.', ''], trim($price));

        return Cents::toDecimal(Cents::fromDecimal($normalized));
    }

    private function assertCsrf(string $id, Request $request): void
    {
        if (!$this->isCsrfTokenValid($id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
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
