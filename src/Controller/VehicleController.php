<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\Vehicle;
use App\Form\Data\VehicleData;
use App\Form\VehicleType;
use App\Security\Voter\VehicleVoter;
use App\Service\Vehicle\VehicleManagementService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
#[Route('/vehicles')]
final class VehicleController extends AbstractController
{
    #[Route('', name: 'app_vehicle_index', methods: ['GET'])]
    public function index(EntityManagerInterface $em): Response
    {
        $vehicles = $em->getRepository(Vehicle::class)->findBy(
            ['owner' => $this->currentUser()],
            ['plate' => 'ASC']
        );

        return $this->render('vehicle/index.html.twig', [
            'vehicles' => $vehicles,
        ]);
    }

    #[Route('/new', name: 'app_vehicle_new', methods: ['GET', 'POST'])]
    public function new(Request $request, VehicleManagementService $vehicles): Response
    {
        $data = new VehicleData();
        $form = $this->createForm(VehicleType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $vehicles->register($this->currentUser(), $data->brand, $data->model, $data->plate, $data->seats);
                $this->addFlash('success', 'Véhicule enregistré.');

                return $this->redirectToRoute('app_vehicle_index');
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('vehicle/form.html.twig', [
            'form' => $form,
            'title' => 'Ajouter un véhicule',
        ]);
    }

    #[Route('/{id}/edit', name: 'app_vehicle_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(Vehicle $vehicle, Request $request, VehicleManagementService $vehicles): Response
    {
        $this->denyAccessUnlessGranted(VehicleVoter::EDIT, $vehicle);

        $data = new VehicleData();
        $data->brand = (string) $vehicle->getBrand();
        $data->model = (string) $vehicle->getModel();
        $data->plate = (string) $vehicle->getPlate();
        $data->seats = (int) $vehicle->getSeats();

        $form = $this->createForm(VehicleType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $vehicles->update($vehicle, $this->currentUser(), $data->brand, $data->model, $data->plate, $data->seats);
                $this->addFlash('success', 'Véhicule mis à jour.');

                return $this->redirectToRoute('app_vehicle_index');
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('vehicle/form.html.twig', [
            'form' => $form,
            'title' => 'Modifier le véhicule',
        ]);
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
