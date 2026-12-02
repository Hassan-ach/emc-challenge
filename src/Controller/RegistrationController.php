<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\Data\RegistrationData;
use App\Form\RegistrationType;
use App\Service\Auth\RegistrationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        RegistrationService $registration,
        Security $security,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_home');
        }

        $data = new RegistrationData();
        $form = $this->createForm(RegistrationType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $user = $registration->register(
                    $data->email,
                    $data->plainPassword,
                    $data->firstName,
                    $data->lastName,
                    $data->phone,
                );
                $security->login($user);

                $this->addFlash('success', 'Bienvenue. Votre compte est prêt.');

                return $this->redirectToRoute('app_home');
            } catch (\DomainException|\InvalidArgumentException $exception) {
                $form->addError(new FormError($exception->getMessage()));
            }
        }

        return $this->render('security/register.html.twig', [
            'form' => $form,
        ]);
    }
}
