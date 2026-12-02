<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\City;
use App\Entity\PlatformSetting;
use App\Entity\User;
use App\Service\Routing\TripPreviewService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_USER')]
final class TripPreviewController extends AbstractController
{
    #[Route('/trip/preview', name: 'app_trip_preview', methods: ['POST'])]
    public function preview(
        Request $request,
        TripPreviewService $previewService,
        EntityManagerInterface $em,
    ): JsonResponse {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        $payload = json_decode((string) $request->getContent(), true);
        if (!is_array($payload)) {
            return $this->json(['error' => 'Requête invalide'], Response::HTTP_BAD_REQUEST);
        }

        $token = $request->headers->get('X-CSRF-TOKEN', '');
        if (!$this->isCsrfTokenValid('trip_preview', (string) $token)) {
            return $this->json(['error' => 'Jeton CSRF invalide'], Response::HTTP_FORBIDDEN);
        }

        $ids = $payload['cityIds'] ?? [];
        if (!is_array($ids) || count($ids) < 2) {
            return $this->json(['error' => 'Au moins deux villes sont nécessaires'], Response::HTTP_BAD_REQUEST);
        }

        $cities = [];
        foreach ($ids as $id) {
            if (!is_numeric($id)) {
                continue;
            }
            $city = $em->find(City::class, (int) $id);
            if ($city === null) {
                return $this->json(['error' => 'Ville inconnue'], Response::HTTP_BAD_REQUEST);
            }
            $cities[] = $city;
        }

        if (count($cities) < 2) {
            return $this->json(['error' => 'Au moins deux villes sont nécessaires'], Response::HTTP_BAD_REQUEST);
        }

        $setting = $em->find(PlatformSetting::class, 1);
        $rate = $setting?->getSuggestedPricePerKm() ?? '0.725';
        $preview = $previewService->preview($cities, $rate);

        return $this->json([
            'totalKm' => round($preview->totalKmMeters / 1000, 2),
            'suggestedPrice' => $preview->suggestedPriceDirhams,
            'estimated' => $preview->estimated,
            'geometry' => $preview->geometry,
            'legs' => array_map(
                static fn (int $meters): float => round($meters / 1000, 2),
                $preview->legKmMeters
            ),
        ]);
    }
}
