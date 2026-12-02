<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Form\Data\SearchData;
use App\Form\SearchType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    #[Route('/', name: 'app_home')]
    public function index(EntityManagerInterface $em): Response
    {
        $form = $this->createForm(SearchType::class, new SearchData(), [
            'action' => $this->generateUrl('app_search'),
            'method' => 'GET',
        ]);

        $cities = [];
        foreach (['Marrakech', 'Agadir', 'Casablanca', 'Rabat', 'Fès', 'Tanger'] as $name) {
            $city = $em->getRepository(City::class)->findOneBy(['name' => $name]);
            if ($city !== null) {
                $cities[$name] = $city;
            }
        }

        return $this->render('home/index.html.twig', [
            'form' => $form,
            'cities' => $cities,
        ]);
    }
}
