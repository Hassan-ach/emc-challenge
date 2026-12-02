<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\Data\SearchData;
use App\Form\SearchType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(): Response
    {
        $form = $this->createForm(SearchType::class, new SearchData(), [
            'action' => $this->generateUrl('app_search'),
            'method' => 'GET',
        ]);

        return $this->render('home/index.html.twig', [
            'form' => $form,
        ]);
    }
}
