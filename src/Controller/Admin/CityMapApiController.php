<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\Geocoding\CitySuggestion;
use App\Service\Geocoding\GeocodingService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route(path: '/admin/{_locale}/city', requirements: ['_locale' => 'fr|en|ar'], defaults: ['_locale' => 'fr'])]
final class CityMapApiController extends AbstractController
{
    public function __construct(
        private readonly GeocodingService $geocoding,
    ) {
    }

    #[Route(path: '/city-search', name: 'admin_city_search', methods: ['GET'])]
    public function searchCities(Request $request): JsonResponse
    {
        $query = (string) $request->query->get('q', '');
        $results = array_map(
            $this->serializeSuggestion(...),
            $this->geocoding->searchCities($query)
        );

        return new JsonResponse(['results' => $results]);
    }

    #[Route(path: '/city-reverse', name: 'admin_city_reverse', methods: ['GET'])]
    public function reverseCity(Request $request): JsonResponse
    {
        $latitude = $request->query->get('lat');
        $longitude = $request->query->get('lon');
        if (!is_numeric($latitude) || !is_numeric($longitude)) {
            return new JsonResponse(['result' => null], JsonResponse::HTTP_BAD_REQUEST);
        }

        $suggestion = $this->geocoding->reverseAt((float) $latitude, (float) $longitude);

        return new JsonResponse([
            'result' => $suggestion === null ? null : $this->serializeSuggestion($suggestion),
        ]);
    }

    #[Route(path: '/city-place', name: 'admin_city_place', methods: ['GET'])]
    public function resolvePlace(Request $request): JsonResponse
    {
        $osmKey = strtoupper(trim((string) $request->query->get('osm', '')));
        $suggestion = $this->geocoding->resolvePlace($osmKey);

        return new JsonResponse([
            'result' => $suggestion === null ? null : $this->serializeSuggestion($suggestion),
        ]);
    }

    /**
     * @return array{label: string, name: string, region: ?string, latitude: string, longitude: string, osm_key: ?string}
     */
    private function serializeSuggestion(CitySuggestion $suggestion): array
    {
        return [
            'label' => $suggestion->label,
            'name' => $suggestion->name,
            'region' => $suggestion->region,
            'latitude' => $suggestion->latitude,
            'longitude' => $suggestion->longitude,
            'osm_key' => $suggestion->osmKey,
        ];
    }
}