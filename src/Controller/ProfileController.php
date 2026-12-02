<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Review;
use App\Entity\User;
use App\Service\Review\ReviewService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProfileController extends AbstractController
{
    #[Route('/users/{id}', name: 'app_profile_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(User $user, ReviewService $reviews, EntityManagerInterface $em): Response
    {
        $received = $em->getRepository(Review::class)->findBy(
            ['target' => $user],
            ['createdAt' => 'DESC']
        );

        return $this->render('profile/show.html.twig', [
            'profile' => $user,
            'rating' => $reviews->ratingFor($user),
            'reviews' => $received,
        ]);
    }
}
