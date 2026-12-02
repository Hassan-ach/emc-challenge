<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\Data\SearchData;
use App\Form\SearchType;
use App\Service\Search\TripSearchService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SearchController extends AbstractController
{
    #[Route('/search', name: 'app_search', methods: ['GET'])]
    public function search(Request $request, TripSearchService $searchService): Response
    {
        $data = new SearchData();
        $form = $this->createForm(SearchType::class, $data);
        $form->handleRequest($request);

        $results = [];
        $searched = $form->isSubmitted() && $form->isValid();
        if ($searched && $data->departure !== null && $data->arrival !== null && $data->date !== null) {
            $results = $searchService->search($data->departure, $data->arrival, $data->date);
        }

        return $this->render('search/index.html.twig', [
            'form' => $form,
            'results' => $results,
            'searched' => $searched,
            'query' => $data,
        ]);
    }
}
